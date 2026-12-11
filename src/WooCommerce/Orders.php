<?php

declare(strict_types=1);

namespace HsrcpayWp\WooCommerce;

use HsrcpayWp\Connection\Connection;
use HsrcpayWp\Settings;
use HsrcpayWp\Support\Money;
use HsrcpayWp\Vendor\Hsrcpay\Enum\CheckoutSessionStatus;
use HsrcpayWp\Vendor\Hsrcpay\Enum\RefundReason;
use HsrcpayWp\Vendor\Hsrcpay\Model\CheckoutSession;
use HsrcpayWp\Vendor\Hsrcpay\Model\WebhookEvent;

/**
 * Order lifecycle against HSRC Pay: one checkout session per payment attempt, the order status read back from the
 * API (on the shopper's return and on webhooks, never from the request alone), and refunds.
 */
final class Orders
{
    public const META_SESSION = '_hsrcpay_checkout_session_id';
    public const META_ACCOUNT = '_hsrcpay_account_id';
    public const RETURN_ENDPOINT = 'hsrcpay_return';

    public function __construct(
        private readonly Connection $connection,
        private readonly Settings $settings,
    ) {
    }

    public function register(): void
    {
        add_action('woocommerce_api_'.self::RETURN_ENDPOINT, [$this, 'handleReturn']);
        add_action('hsrcpay_webhook_event', [$this, 'handleWebhook']);
    }

    /**
     * Opens a checkout session for the order and returns the hosted checkout URL.
     *
     * @throws \RuntimeException when HSRC Pay gives no checkout URL
     */
    public function startCheckout(\WC_Order $order): string
    {
        $accountId = $this->settings->activeAccountId();
        $currency = $order->get_currency();
        $returnUrl = add_query_arg(['order_id' => $order->get_id(), 'key' => $order->get_order_key()], WC()->api_request_url(self::RETURN_ENDPOINT));

        $session = $this->connection->client()->checkoutSessions->create([
            'account_id' => $accountId,
            'currency' => $currency,
            'amount' => Money::toMinor((string) $order->get_total(), $currency),
            'url' => $order->get_checkout_payment_url(),
            'success_url' => $returnUrl,
            'cancel_url' => $order->get_cancel_order_url_raw(),
            'metadata' => [
                'source' => 'woocommerce',
                'wc_order_id' => (string) $order->get_id(),
                'wc_order_number' => (string) $order->get_order_number(),
                'site_url' => home_url(),
            ],
        ]);
        if (null === $session->checkout_url || '' === $session->checkout_url) {
            throw new \RuntimeException('HSRC Pay returned no checkout URL. Check that the account has an active publishable key.');
        }

        $order->update_meta_data(self::META_SESSION, $session->id);
        $order->update_meta_data(self::META_ACCOUNT, $accountId);
        $order->save();

        return $session->checkout_url;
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
            wc_get_logger()->warning('HSRC Pay return sync failed for order '.$order->get_id().': '.$error->getMessage(), ['source' => 'hsrcpay']);
        }

        wp_safe_redirect($order->has_status(['failed', 'cancelled']) ? $order->get_checkout_payment_url() : $order->get_checkout_order_received_url());
        exit;
    }

    /** Checkout session and payment events: find the order from the session's metadata and sync it. */
    public function handleWebhook(WebhookEvent $event): void
    {
        $object = $event->data->object;
        if (!\is_array($object)) {
            return;
        }
        $type = $object['object'] ?? null;
        $sessionId = 'checkout_session' === $type ? ($object['id'] ?? null) : ($object['checkout_session_id'] ?? null);
        if (!\is_string($sessionId) || '' === $sessionId) {
            return;
        }
        // A session carries the order id in its metadata; a payment does not, so it is found through the order meta.
        $metadata = \is_array($object['metadata'] ?? null) ? $object['metadata'] : [];
        $orderId = \is_string($metadata['wc_order_id'] ?? null) ? $metadata['wc_order_id'] : $this->orderIdForSession($sessionId);
        $order = null === $orderId ? null : wc_get_order((int) $orderId);
        if ($order instanceof \WC_Order && $order->get_meta(self::META_SESSION) === $sessionId) {
            $this->sync($order);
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
        if ((string) $order->get_id() !== (string) ($session->metadata['wc_order_id'] ?? '')) {
            return;
        }

        switch ($session->status) {
            case CheckoutSessionStatus::COMPLETED:
                if (!$order->is_paid() && $this->amountMatches($order, $session)) {
                    $order->payment_complete((string) $session->payment_id);
                    $order->add_order_note(sprintf(
                        /* translators: %s: payment id */
                        __('HSRC Pay payment %s succeeded.', 'hsrcpay'),
                        (string) $session->payment_id,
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
                if ($order->has_status('pending')) {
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
     * Refunds the order's payment in full.
     *
     * @throws \RuntimeException on a partial amount or an order without an HSRC Pay payment
     */
    public function refund(\WC_Order $order, ?string $amount, string $reason): void
    {
        $paymentId = (string) $order->get_transaction_id();
        if ('' === $paymentId) {
            throw new \RuntimeException(esc_html__('This order has no HSRC Pay payment.', 'hsrcpay'));
        }
        $currency = $order->get_currency();
        if (null !== $amount && Money::toMinor($amount, $currency) !== Money::toMinor((string) $order->get_total(), $currency)) {
            throw new \RuntimeException(esc_html__('HSRC Pay refunds the whole payment. Refund the full order total.', 'hsrcpay'));
        }

        $params = '' !== trim($reason)
            ? ['reason' => RefundReason::OTHER, 'reason_other' => mb_substr(trim($reason), 0, 500)]
            : ['reason' => RefundReason::CUSTOMER_REQUEST];
        $params['metadata'] = ['source' => 'woocommerce', 'wc_order_id' => (string) $order->get_id()];
        $payment = $this->connection->client()->payments->refund($paymentId, $params);

        $order->add_order_note(sprintf(
            /* translators: 1: payment id, 2: payment status */
            __('HSRC Pay refunded payment %1$s (status %2$s).', 'hsrcpay'),
            $payment->id,
            $payment->status,
        ));
    }

    private function amountMatches(\WC_Order $order, CheckoutSession $session): bool
    {
        $currency = $order->get_currency();

        return strtoupper($session->currency) === strtoupper($currency)
            && $session->final_amount === Money::toMinor((string) $order->get_total(), $currency);
    }

    private function orderIdForSession(string $sessionId): ?string
    {
        $orders = wc_get_orders([
            'limit' => 1,
            'return' => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one exact-match lookup per webhook or return.
            'meta_query' => [['key' => self::META_SESSION, 'value' => $sessionId]],
        ]);

        return \is_array($orders) && isset($orders[0]) ? (string) $orders[0] : null;
    }
}
