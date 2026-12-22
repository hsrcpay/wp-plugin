<?php
/**
 * Deleting the plugin removes everything it stored on the site. The installation at HSRC Pay is revoked by
 * "Disconnect" in Settings > HSRC Pay, or by removing the site in the HSRC Pay dashboard.
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

foreach (['hsrcpay_connection', 'hsrcpay_refresh_lock', 'hsrcpay_settings', 'hsrcpay_webhooks', 'hsrcpay_version', 'woocommerce_hsrcpay_settings'] as $hsrcpay_option) {
    delete_option($hsrcpay_option);
}
delete_metadata('user', 0, '_hsrcpay_customers', '', true);
