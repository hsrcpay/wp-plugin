<?php
/**
 * Plugin Name:       HSRC Pay
 * Plugin URI:        https://github.com/hsrcpay/wp-plugin
 * Description:       Accept payments with HSRC Pay: payment links on any WordPress site and a WooCommerce payment method.
 * x-release-please-start-version
 * Version:           0.1.1
 * x-release-please-end
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            HSRC Pay
 * Author URI:        https://hsrcpay.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hsrcpay
 * WC requires at least: 8.2
 * WC tested up to:   11.3
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('HSRCPAY_WP_VERSION', '0.1.1'); // x-release-please-version
define('HSRCPAY_WP_FILE', __FILE__);
define('HSRCPAY_WP_DIR', plugin_dir_path(__FILE__));
define('HSRCPAY_WP_URL', plugin_dir_url(__FILE__));

foreach (['vendor-prefixed/autoload.php', 'vendor/autoload.php'] as $hsrcpay_autoload) {
    if (is_readable(HSRCPAY_WP_DIR.$hsrcpay_autoload)) {
        require_once HSRCPAY_WP_DIR.$hsrcpay_autoload;
    }
}
unset($hsrcpay_autoload);

if (!class_exists(HsrcpayWp\Plugin::class)) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>'.esc_html__('HSRC Pay is missing its dependencies. Install the release ZIP, or run composer install in the plugin folder.', 'hsrcpay').'</p></div>';
    });

    return;
}

HsrcpayWp\Plugin::boot(__FILE__);
