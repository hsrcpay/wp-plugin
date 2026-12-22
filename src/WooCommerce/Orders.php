<?php

declare(strict_types=1);

namespace HsrcpayWp\WooCommerce;

use HsrcpayWp\Connection\ApiClients;
use HsrcpayWp\Settings;
use HsrcpayWp\Support\Money;
use HsrcpayWp\Vendor\Hsrcpay\Enum\CheckoutSessionStatus;
use HsrcpayWp\Vendor\Hsrcpay\Enum\RefundPaymentParamsReason;
use HsrcpayWp\Vendor\Hsrcpay\Exception\ApiException;

/**
 * Order lifecycle against HSRC Pay: one checkout session per payment attempt, the order status read back from the
 * API (on the shopper's return and on webhooks, never from the request alone), and refunds.
 */
final class Orders
{
    public const META_SESSION = '_hsrcpay_checkout_session_id';
    public const META_ACCOUNT = '_hsrcpay_account_id';
    /** The second payment of an order that was paid twice, noted once. */
    public const META_DUPLICATE = '_hsrcpay_duplicate_payment_id';
    public const RETURN_ENDPOINT = 'hsrcpay_return';

    public function __construct(
        private readonly ApiClients $connection,
        private readonly Settings $settings,
        private readonly Customers $customers,
        private readonly RefundSync $refunds,
    ) {
    }

    public function register(): void
    {
        add_action('woocommerce_api_'.self::RETURN_ENDPOINT, [$this, 'handleReturn']);
        add_action('hsrcpay_webhook_event', [$this, 'handleWebhook']);
    }

    /**
     * Opens a checkout session for the order and returns the hosted checkout URL. An earlier session of the order is
     * closed, so the shopper cannot pay twice; when it was already paid, the order is settled and the thank-you page
     * is returned instead.
     *
     * @throws \RuntimeException when HSRC Pay gives no checkout URL
     */
    public function startCheckout(\WC_Order $order): string
    {
        $previous = (string) $order->get_meta(self::META_SESSION);
        if ('' !== $previous && $this->settle($order, $previous)) {
            return $order->get_checkout_order_received_url();
        }

        $accountId = $this->settings->activeAccountId();
        $session = $this->createSession($order, $accountId, $this->customers->idFor($order, $accountId));
        if ('' === ($session['checkout_url'] ?? '')) {
            throw new \RuntimeException('HSRC Pay returned no checkout URL. Check that the account has an active publishable key.');
        }

        // Saved before the old session is closed: its "expired" webhook must not cancel the order.
        $order->update_meta_data(self::META_SESSION, $session['id']);
        $order->update_meta_data(self::META_ACCOUNT, $accountId);
        $order->save();
        if ('' !== $previous) {
            $this->expire($previous);
        }

        return $session['checkout_url'];
    }

    /** The shopper's return from the hosted checkout: sync the order, then show the thank-you or the cart. */
    public function handleReturn(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- a redirect from the hosted checkout; the order key authenticates it and the status is read from the API.
        $orderId = isset($_GET['order_id']) ? absint(wp_unslash($_GET['order_id'])) : 0;
        $key = isset($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $order = wc_get_order($orderId);
        if (!$order instanceof \WC_Order || !hash_equals($order->get_order_key(), $key)) {
            wp_safe_redirect(wc_get_cart_url());
            exit;
        }

        try {
            $this->sync($order);
        } catch (\Throwable $error) {
            $this->warn('return sync failed for order '.$order->get_id().': '.$error->getMessage());
        }

        wp_safe_redirect($order->has_status(['failed', 'cancelled']) ? $order->get_checkout_payment_url() : $order->get_checkout_order_received_url());
        exit;
    }

    /**
     * Checkout session and payment events: find the order, then read the truth from the API.
     *
     * @param array<string, mixed> $event
     */
    public function handleWebhook(array $event): void
    {
        $object = \is_array($event['data'] ?? null) ? ($event['data']['object'] ?? null) : null;
        if (!\is_array($object)) {
            return;
        }
        $isSession = 'checkout_session' === ($object['object'] ?? null);
        $sessionId = $isSession ? ($object['id'] ?? null) : ($object['checkout_session_id'] ?? null);
        if (!\is_string($sessionId) || '' === $sessionId) {
            return;
        }
        // A session carries the order id in its metadata; a payment does not, so it is found through the order meta.
        $metadata = \is_array($object['metadata'] ?? null) ? $object['metadata'] : [];
        $orderId = \is_string($metadata['wc_order_id'] ?? null) ? $metadata['wc_order_id'] : $this->orderIdForSession($sessionId);
        $order = null === $orderId ? null : wc_get_order((int) $orderId);
        if (!$order instanceof \WC_Order) {
            return;
        }
        if ($order->get_meta(self::META_SESSION) !== $sessionId) {
            if ($isSession) {
                $this->syncEarlierSession($order, $sessionId);
            }

            return;
        }
        // `payment.updated` is frequent: only a refund makes it worth a call.
        if ('payment.updated' !== ($event['event'] ?? null)) {
            $this->sync($order);
        }
        if (!$isSession && (int) ($object['refunded_amount'] ?? 0) > 0) {
            $this->refunds->sync($order);
        }
    }

    /**
     * Reads the order's checkout session from the API and moves the order: completed sessions pay it, failed ones fail
     * it, expired and cancelled ones cancel an unpaid order. A paid order is never moved back.
     */
    public function sync(\WC_Order $order): void
    {
        $sessionId = (string) $order->get_meta(self::META_SESSION);
        if ('' === $sessionId) {
            return;
        }
        $session = $this->connection->client()->checkoutSessions->retrieve($sessionId);
        if ($this->belongsTo($session, $order)) {
            $this->apply($order, $session);
        }
    }

    /**
     * Moves the order to what the session says.
     *
     * @param array<string, mixed> $session
     */
    private function apply(\WC_Order $order, array $session): void
    {
        $paymentId = (string) ($session['payment_id'] ?? '');
        switch ($session['status']) {
            case CheckoutSessionStatus::COMPLETED:
                if ('' !== (string) $order->get_transaction_id()) {
                    break; // settled before, and possibly refunded since
                }
                if (!$order->is_paid() && $this->amountMatches($order, $session)) {
                    $order->payment_complete($paymentId);
                    $order->add_order_note(sprintf(
                        /* translators: %s: payment id */
                        __('HSRC Pay payment %s succeeded.', 'hsrcpay'),
                        $paymentId,
                    ));
                } elseif (!$order->is_paid()) {
                    $order->update_status('on-hold', __('HSRC Pay was paid a different amount than the order total. Check the payment in the HSRC Pay dashboard.', 'hsrcpay'));
                }
                break;
            case CheckoutSessionStatus::FAILED:
                if (!$order->is_paid() && !$order->has_status('failed')) {
                    $order->update_status('failed', __('HSRC Pay payment failed.', 'hsrcpay'));
                }
                break;
            case CheckoutSessionStatus::EXPIRED:
            case CheckoutSessionStatus::CANCELLED:
                // on-hold: the shopper came back before the payment finished, and it never did.
                if ($order->has_status(['pending', 'on-hold'])) {
                    $order->update_status('cancelled', __('HSRC Pay checkout expired or was cancelled.', 'hsrcpay'));
                }
                break;
            default:
                if ($order->has_status('pending')) {
                    $order->update_status('on-hold', __('Waiting for HSRC Pay to confirm the payment.', 'hsrcpay'));
                }
        }
    }

    /**
     * Refunds `$amount` of the order's payment, or everything left when it is null.
     *
     * @throws \RuntimeException on an order without an HSRC Pay payment
     */
    public function refund(\WC_Order $order, ?string $amount, string $reason): void
    {
        $paymentId = (string) $order->get_transaction_id();
        if ('' === $paymentId) {
            throw new \RuntimeException(esc_html__('This order has no HSRC Pay payment.', 'hsrcpay'));
        }
        $currency = $order->get_currency();
        $params = '' !== trim($reason)
            ? ['reason' => RefundPaymentParamsReason::OTHER, 'reason_other' => mb_substr(trim($reason), 0, 500)]
            : ['reason' => RefundPaymentParamsReason::CUSTOMER_REQUEST];
        if (null !== $amount) {
            $params['amount'] = Money::toMinor($amount, $currency);
        }
        $params['metadata'] = ['source' => 'woocommerce', 'wc_order_id' => (string) $order->get_id()];
        $payment = $this->connection->client()->payments->refund($paymentId, $params);

        $order->add_order_note(sprintf(
            /* translators: 1: refunded amount so far, 2: currency, 3: payment id */
            __('HSRC Pay has refunded %1$s %2$s of payment %3$s.', 'hsrcpay'),
            Money::toMajor((int) $payment['refunded_amount'], $currency),
            $currency,
            $payment['id'],
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function createSession(\WC_Order $order, string $accountId, ?string $customerId): array
    {
        $currency = $order->get_currency();
        $params = [
            'account_id' => $accountId,
            'currency' => $currency,
            'amount' => Money::toMinor((string) $order->get_total(), $currency),
            'url' => $order->get_checkout_payment_url(),
            'success_url' => add_query_arg(['order_id' => $order->get_id(), 'key' => $order->get_order_key()], WC()->api_request_url(self::RETURN_ENDPOINT)),
            'cancel_url' => $order->get_cancel_order_url_raw(),
            'metadata' => [
                'source' => 'woocommerce',
                'wc_order_id' => (string) $order->get_id(),
                'wc_order_number' => (string) $order->get_order_number(),
                'site_url' => home_url(),
            ],
        ];
        $sessions = $this->connection->client()->checkoutSessions;
        if (null === $customerId) {
            return $sessions->create($params);
        }
        try {
            return $sessions->create($params + ['customer_id' => $customerId]);
        } catch (ApiException $error) {
            if (!\in_array($error->status, [400, 404, 422], true)) {
                throw $error;
            }
            // The customer may have been deleted at HSRC Pay. The order is still payable without one.
            $this->customers->forget($order, $accountId);

            return $sessions->create($params);
        }
    }

    /** Settles the order when its session was already paid; true means no new checkout. A failed read never blocks one. */
    private function settle(\WC_Order $order, string $sessionId): bool
    {
        try {
            $session = $this->connection->client()->checkoutSessions->retrieve($sessionId);
        } catch (\Throwable $error) {
            $this->warn('previous session check failed for order '.$order->get_id().': '.$error->getMessage());

            return false;
        }
        if (CheckoutSessionStatus::COMPLETED !== $session['status'] || !$this->belongsTo($session, $order)) {
            return false;
        }
        $this->apply($order, $session);

        return true;
    }

    private function expire(string $sessionId): void
    {
        try {
            $this->connection->client()->checkoutSessions->expire($sessionId);
        } catch (\Throwable $error) {
            // Already closed, or being paid right now: syncEarlierSession() handles a late payment.
            $this->warn('session '.$sessionId.' was not closed: '.$error->getMessage());
        }
    }

    /**
     * A session the order has replaced. When it was paid after all, it pays an unpaid order; on a paid one the merchant
     * is told about the second payment. Two shops can share one HSRC Pay account and use the same order numbers, so the
     * site must match too.
     */
    private function syncEarlierSession(\WC_Order $order, string $sessionId): void
    {
        $session = $this->connection->client()->checkoutSessions->retrieve($sessionId);
        if (CheckoutSessionStatus::COMPLETED !== $session['status'] || !$this->belongsTo($session, $order) || home_url() !== ($session['metadata']['site_url'] ?? '')) {
            return;
        }
        $paymentId = (string) ($session['payment_id'] ?? '');
        if (!$order->is_paid() && '' === (string) $order->get_transaction_id()) {
            $order->update_meta_data(self::META_SESSION, $sessionId);
            $order->save();
            $this->apply($order, $session);
        } elseif ($order->get_transaction_id() !== $paymentId && $order->get_meta(self::META_DUPLICATE) !== $paymentId) {
            $order->update_meta_data(self::META_DUPLICATE, $paymentId);
            $order->save();
            $order->add_order_note(sprintf(
                /* translators: %s: payment id */
                __('This order was paid twice. Refund the extra payment %s in the HSRC Pay dashboard.', 'hsrcpay'),
                $paymentId,
            ));
        }
    }

    /**
     * @param array<string, mixed> $session
     */
    private function belongsTo(array $session, \WC_Order $order): bool
    {
        return (string) $order->get_id() === (string) ($session['metadata']['wc_order_id'] ?? '');
    }

    /**
     * @param array<string, mixed> $session
     */
    private function amountMatches(\WC_Order $order, array $session): bool
    {
        $currency = $order->get_currency();

        return strtoupper((string) $session['currency']) === strtoupper($currency)
            && (int) ($session['final_amount'] ?? -1) === Money::toMinor((string) $order->get_total(), $currency);
    }

    private function warn(string $message): void
    {
        wc_get_logger()->warning('HSRC Pay '.$message, ['source' => 'hsrcpay']);
    }

    private function orderIdForSession(string $sessionId): ?string
    {
        $orders = wc_get_orders([
            'limit' => 1,
            'return' => 'ids',
            // Not `meta_query`: WooCommerce ignores it on the older (post based) order storage and returns the newest order.
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one exact-match lookup per webhook or return.
            'meta_key' => self::META_SESSION,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- see above.
            'meta_value' => $sessionId,
        ]);

        return \is_array($orders) && isset($orders[0]) ? (string) $orders[0] : null;
    }
}
