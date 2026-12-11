<?php

declare(strict_types=1);

namespace HsrcpayWp\WooCommerce;

use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;
use Automattic\WooCommerce\Utilities\FeaturesUtil;

/**
 * WooCommerce support. Loaded only when WooCommerce is active; without it the plugin still serves payment links.
 */
final class Module
{
    public function __construct(private readonly Orders $orders)
    {
    }

    /** Hooks that must run before WooCommerce initialises (feature compatibility). */
    public static function declareCompatibility(string $pluginFile): void
    {
        add_action('before_woocommerce_init', static function () use ($pluginFile): void {
            if (class_exists(FeaturesUtil::class)) {
                FeaturesUtil::declare_compatibility('custom_order_tables', $pluginFile, true);
                FeaturesUtil::declare_compatibility('cart_checkout_blocks', $pluginFile, true);
            }
        });
    }

    public static function isWooCommerceActive(): bool
    {
        return class_exists(\WooCommerce::class);
    }

    public function register(): void
    {
        $this->orders->register();
        add_filter('woocommerce_payment_gateways', static function (array $gateways): array {
            $gateways[] = Gateway::class;

            return $gateways;
        });
        add_action('woocommerce_blocks_payment_method_type_registration', static function (PaymentMethodRegistry $registry): void {
            $registry->register(new BlocksSupport());
        });
    }
}
