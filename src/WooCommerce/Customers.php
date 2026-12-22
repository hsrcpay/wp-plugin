<?php

declare(strict_types=1);

namespace HsrcpayWp\WooCommerce;

use HsrcpayWp\Connection\ApiClients;

/**
 * The HSRC Pay customer of a signed-in shopper, so their payments show under one customer. Found by the reference this
 * site gives it, never by e-mail: anyone can type somebody else's address. Guests get none.
 */
final class Customers
{
    /** User meta: HSRC Pay account id => customer id (live and sandbox accounts have their own customers). */
    public const META = '_hsrcpay_customers';

    public function __construct(private readonly ApiClients $connection)
    {
    }

    /** Null for a guest order, and when HSRC Pay cannot link the customer: a payment never fails because of it. */
    public function idFor(\WC_Order $order, string $accountId): ?string
    {
        $userId = (int) $order->get_customer_id();
        if ($userId <= 0) {
            return null;
        }
        $known = $this->known($userId);
        if (isset($known[$accountId])) {
            return $known[$accountId];
        }

        try {
            $id = $this->findOrCreate($order, $accountId, $userId);
        } catch (\Throwable $error) {
            wc_get_logger()->warning('HSRC Pay customer link failed for user '.$userId.': '.$error->getMessage(), ['source' => 'hsrcpay']);

            return null;
        }
        update_user_meta($userId, self::META, [$accountId => $id] + $known);

        return $id;
    }

    /** Drops a link the API no longer accepts; the next order makes a new one. */
    public function forget(\WC_Order $order, string $accountId): void
    {
        $userId = (int) $order->get_customer_id();
        $known = $this->known($userId);
        unset($known[$accountId]);
        update_user_meta($userId, self::META, $known);
    }

    /** `wordpress:shop.example:42`: the same user gets the same customer after a reinstall. */
    public static function reference(int $userId): string
    {
        return 'wordpress:'.preg_replace('#^https?://#', '', rtrim(home_url(), '/')).':'.$userId;
    }

    private function findOrCreate(\WC_Order $order, string $accountId, int $userId): string
    {
        $customers = $this->connection->client()->customers;
        $reference = self::reference($userId);
        $found = $customers->list(['account_id' => $accountId, 'external_reference' => $reference, 'limit' => 1])->data;
        if (isset($found[0])) {
            return $found[0]['id'];
        }
        $email = (string) $order->get_billing_email();
        $name = trim($order->get_formatted_billing_full_name());
        $params = [
            'account_id' => $accountId,
            'name' => '' !== $name ? $name : ('' !== $email ? $email : $reference),
            'external_reference' => $reference,
            'metadata' => ['source' => 'woocommerce', 'wp_user_id' => (string) $userId, 'site_url' => home_url()],
        ];
        if (false !== is_email($email)) {
            $params['email'] = $email;
        }
        if ('' !== (string) $order->get_billing_country()) {
            $params['country'] = $order->get_billing_country();
        }

        return $customers->create($params)['id'];
    }

    /** @return array<string, string> */
    private function known(int $userId): array
    {
        $stored = get_user_meta($userId, self::META, true);

        return \is_array($stored) ? array_filter($stored, 'is_string') : [];
    }
}
