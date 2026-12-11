<?php

declare(strict_types=1);

namespace HsrcpayWp;

use HsrcpayWp\Admin\SettingsPage;
use HsrcpayWp\Connection\Connection;
use HsrcpayWp\Connection\Secrets;
use HsrcpayWp\Connection\TokenStore;
use HsrcpayWp\PaymentLinks\PaymentLinks;
use HsrcpayWp\Support\SystemClock;
use HsrcpayWp\Webhooks\WebhookController;
use HsrcpayWp\Webhooks\WebhookRegistrar;
use HsrcpayWp\WooCommerce\Module;
use HsrcpayWp\WooCommerce\Orders;

/**
 * Composition root: builds the services once and hooks them into WordPress. The WooCommerce module is wired only
 * when WooCommerce is active.
 */
final class Plugin
{
    private static ?self $instance = null;

    private function __construct(
        private readonly Settings $settings,
        private readonly Connection $connection,
        private readonly WebhookRegistrar $webhooks,
        private readonly Orders $orders,
    ) {
    }

    public static function boot(string $pluginFile): void
    {
        if (null !== self::$instance) {
            return;
        }
        $clock = new SystemClock();
        $secrets = Secrets::forSite();
        $settings = new Settings();
        $connection = new Connection(new TokenStore($secrets, $clock), $settings, $clock);
        $webhooks = new WebhookRegistrar($connection, $secrets);
        self::$instance = new self($settings, $connection, $webhooks, new Orders($connection, $settings));

        Module::declareCompatibility($pluginFile);
        add_action('plugins_loaded', [self::$instance, 'wire']);
    }

    public static function instance(): self
    {
        return self::$instance ?? throw new \LogicException('HSRC Pay is not booted');
    }

    public function connection(): Connection
    {
        return $this->connection;
    }

    public function orders(): Orders
    {
        return $this->orders;
    }

    /** @internal runs on `plugins_loaded`, after WooCommerce has loaded */
    public function wire(): void
    {
        (new SettingsPage($this->connection, $this->settings, $this->webhooks))->register();
        $paymentLinks = new PaymentLinks($this->connection, $this->settings);
        add_action('init', [$paymentLinks, 'register']);
        $controller = new WebhookController($this->webhooks);
        add_action('rest_api_init', [$controller, 'register']);

        if (Module::isWooCommerceActive()) {
            (new Module($this->orders))->register();
        }
    }
}
