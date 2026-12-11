<?php

declare(strict_types=1);

namespace HsrcpayWp\WooCommerce;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * The payment method in the block-based (Cart and Checkout blocks) checkout. Payment itself runs through
 * `Gateway::process_payment`, as in the classic checkout.
 */
final class BlocksSupport extends AbstractPaymentMethodType
{
    /** @var string */
    protected $name = Gateway::ID;

    public function initialize(): void
    {
        $this->settings = get_option('woocommerce_'.Gateway::ID.'_settings', []);
    }

    public function is_active(): bool
    {
        $gateways = WC()->payment_gateways()->payment_gateways();

        return isset($gateways[Gateway::ID]) && $gateways[Gateway::ID]->is_available();
    }

    /** @return list<string> */
    public function get_payment_method_script_handles(): array
    {
        wp_register_script(
            'hsrcpay-wc-blocks',
            HSRCPAY_WP_URL.'assets/js/wc-blocks.js',
            ['wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities', 'wp-i18n'],
            HSRCPAY_WP_VERSION,
            true,
        );
        wp_set_script_translations('hsrcpay-wc-blocks', 'hsrcpay');

        return ['hsrcpay-wc-blocks'];
    }

    /** @return array<string, mixed> */
    public function get_payment_method_data(): array
    {
        return [
            'title' => $this->get_setting('title'),
            'description' => $this->get_setting('description'),
            'supports' => ['products'],
        ];
    }
}
