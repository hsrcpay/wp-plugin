<?php

declare(strict_types=1);

namespace HsrcpayWp\WooCommerce;

use HsrcpayWp\Admin\SettingsPage;
use HsrcpayWp\Plugin;

/**
 * The WooCommerce payment method. The order is paid on HSRC Pay's hosted checkout: the shop never sees card data.
 * Connection and account live in Settings > HSRC Pay; this screen only holds what the shopper sees.
 */
final class Gateway extends \WC_Payment_Gateway
{
    public const ID = 'hsrcpay';

    public function __construct()
    {
        $this->id = self::ID;
        $this->method_title = __('HSRC Pay', 'hsrcpay');
        $this->method_description = sprintf(
            /* translators: %s: settings page URL */
            __('Customers pay on the HSRC Pay hosted checkout. Connect your account in <a href="%s">Settings > HSRC Pay</a>.', 'hsrcpay'),
            esc_url(SettingsPage::url()),
        );
        $this->has_fields = false;
        $this->supports = ['products', 'refunds'];

        $this->init_form_fields();
        $this->init_settings();
        $this->title = (string) $this->get_option('title');
        $this->description = (string) $this->get_option('description');
        $this->enabled = (string) $this->get_option('enabled');

        add_action('woocommerce_update_options_payment_gateways_'.$this->id, [$this, 'process_admin_options']);
    }

    public function init_form_fields(): void
    {
        $this->form_fields = [
            'enabled' => [
                'title' => __('Enable', 'hsrcpay'),
                'type' => 'checkbox',
                'label' => __('Enable HSRC Pay', 'hsrcpay'),
                'default' => 'no',
            ],
            'title' => [
                'title' => __('Title', 'hsrcpay'),
                'type' => 'text',
                'default' => __('Card or other methods (HSRC Pay)', 'hsrcpay'),
                'desc_tip' => true,
                'description' => __('Shown to customers at checkout.', 'hsrcpay'),
            ],
            'description' => [
                'title' => __('Description', 'hsrcpay'),
                'type' => 'textarea',
                'default' => __('You will be redirected to a secure HSRC Pay page to pay.', 'hsrcpay'),
            ],
        ];
    }

    public function is_available(): bool
    {
        return parent::is_available() && Plugin::instance()->connection()->isConnected();
    }

    /**
     * @return array{result: string, redirect?: string}
     */
    public function process_payment($order_id): array
    {
        $order = wc_get_order($order_id);
        if (!$order instanceof \WC_Order) {
            wc_add_notice(__('Order not found.', 'hsrcpay'), 'error');

            return ['result' => 'failure'];
        }

        try {
            $url = Plugin::instance()->orders()->startCheckout($order);
        } catch (\Throwable $error) {
            wc_get_logger()->error('HSRC Pay checkout failed for order '.$order->get_id().': '.$error->getMessage(), ['source' => 'hsrcpay']);
            wc_add_notice(__('The payment could not be started. Please try again or choose another payment method.', 'hsrcpay'), 'error');

            return ['result' => 'failure'];
        }

        return ['result' => 'success', 'redirect' => $url];
    }

    /**
     * Full refunds only: the API refunds a payment as a whole.
     *
     * @param int        $order_id
     * @param float|null $amount
     * @param string     $reason
     */
    public function process_refund($order_id, $amount = null, $reason = ''): bool|\WP_Error
    {
        $order = wc_get_order($order_id);
        if (!$order instanceof \WC_Order) {
            return new \WP_Error('hsrcpay_refund', __('Order not found.', 'hsrcpay'));
        }

        try {
            Plugin::instance()->orders()->refund($order, null === $amount ? null : (string) $amount, (string) $reason);
        } catch (\Throwable $error) {
            return new \WP_Error('hsrcpay_refund', $error->getMessage());
        }

        return true;
    }
}
