<?php

declare(strict_types=1);

namespace HsrcpayWp;

/**
 * Fixed facts of the plugin. The client id is HSRC Pay's public OAuth client of the WordPress platform: it ships in
 * the plugin, is the same on every site and is never generated or entered by the merchant.
 */
final class Config
{
    /** OAuth client of the `wordpress` integration (WordPress and WooCommerce). Public: PKCE only, no secret. */
    public const CLIENT_ID = 'hsrcpay_wordpress';

    public const DEFAULT_API_BASE_URL = 'https://api.hsrcpay.com';
    public const DEFAULT_DASHBOARD_URL = 'https://dashboard.hsrcpay.com';

    /**
     * Events the webhook endpoint is registered for. The API refuses the whole registration when one is not in its
     * public catalog. A partial refund only sends `payment.updated`.
     */
    public const WEBHOOK_EVENTS = [
        'checkout_session.captured',
        'checkout_session.failed',
        'checkout_session.expired',
        'payment.succeeded',
        'payment.updated',
        'payment.refunded',
    ];

    private function __construct()
    {
    }

    /** API origin; `HSRCPAY_API_BASE_URL` in wp-config.php points the plugin at another environment. */
    public static function apiBaseUrl(): string
    {
        return rtrim(\defined('HSRCPAY_API_BASE_URL') ? (string) \constant('HSRCPAY_API_BASE_URL') : self::DEFAULT_API_BASE_URL, '/');
    }

    /** Dashboard origin of the consent page; `HSRCPAY_DASHBOARD_URL` in wp-config.php overrides it. */
    public static function dashboardUrl(): string
    {
        return rtrim(\defined('HSRCPAY_DASHBOARD_URL') ? (string) \constant('HSRCPAY_DASHBOARD_URL') : self::DEFAULT_DASHBOARD_URL, '/');
    }
}
