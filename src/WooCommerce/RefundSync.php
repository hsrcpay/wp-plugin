<?php

declare(strict_types=1);

namespace HsrcpayWp\WooCommerce;

use HsrcpayWp\Connection\ApiClients;
use HsrcpayWp\Support\Clock;
use HsrcpayWp\Support\Money;

/**
 * Records refunds made in the HSRC Pay dashboard on the WooCommerce order. Only the difference to what the order
 * already shows is added, so a refund made in WooCommerce and a repeated webhook add nothing.
 */
final class RefundSync
{
    private const LOCK = 'hsrcpay_refund_lock_';
    /** A lock older than this belongs to a request that died. */
    private const LOCK_TTL = 60;

    public function __construct(
        private readonly ApiClients $connection,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @throws \RuntimeException when another request is recording a refund of the order; HSRC Pay sends the event again
     */
    public function sync(\WC_Order $order): void
    {
        $paymentId = (string) $order->get_transaction_id();
        if ('' === $paymentId) {
            return;
        }
        $lock = self::LOCK.$order->get_id();
        if (!$this->lock($lock)) {
            throw new \RuntimeException('A refund of this order is being recorded');
        }
        try {
            $currency = $order->get_currency();
            $refunded = (int) $this->connection->client()->payments->retrieve($paymentId)['refunded_amount'];
            // Read again under the lock: another request may have recorded a refund meanwhile.
            $fresh = wc_get_order($order->get_id());
            $recorded = $fresh instanceof \WC_Order ? Money::toMinor((float) $fresh->get_total_refunded(), $currency) : $refunded;
            if ($refunded > $recorded) {
                $result = wc_create_refund([
                    'order_id' => $order->get_id(),
                    'amount' => Money::toMajor($refunded - $recorded, $currency),
                    'reason' => __('Refunded in HSRC Pay', 'hsrcpay'),
                    'refund_payment' => false,
                    'restock_items' => false,
                ]);
                if ($result instanceof \WP_Error) {
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- answered as a plain 500, never printed.
                    throw new \RuntimeException($result->get_error_message());
                }
            }
        } finally {
            delete_option($lock);
        }
    }

    /** `add_option` inserts a unique row, so only one process wins; a stale lock is taken over. */
    private function lock(string $name): bool
    {
        $now = $this->clock->now();
        if (add_option($name, (string) $now, '', false)) {
            return true;
        }
        wp_cache_delete($name, 'options');
        if ($now - (int) get_option($name, '0') < self::LOCK_TTL) {
            return false;
        }
        delete_option($name);

        return add_option($name, (string) $now, '', false);
    }
}
