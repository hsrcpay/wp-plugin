<?php

declare(strict_types=1);

namespace HsrcpayWp\Admin;

use HsrcpayWp\Connection\Connection;
use HsrcpayWp\Connection\ConnectionException;
use HsrcpayWp\PaymentLinks\PaymentLinks;
use HsrcpayWp\Settings;
use HsrcpayWp\Webhooks\WebhookRegistrar;

/**
 * Settings > HSRC Pay: connect and disconnect the site, pick the account, switch the sandbox on.
 */
final class SettingsPage
{
    public const SLUG = 'hsrcpay';
    private const CAPABILITY = 'manage_options';
    private const NOTICE = 'hsrcpay_notice';

    public function __construct(
        private readonly Connection $connection,
        private readonly Settings $settings,
        private readonly WebhookRegistrar $webhooks,
    ) {
    }

    public function register(): void
    {
        add_action('admin_menu', function (): void {
            add_options_page(__('HSRC Pay', 'hsrcpay'), __('HSRC Pay', 'hsrcpay'), self::CAPABILITY, self::SLUG, [$this, 'render']);
        });
        add_action('admin_post_hsrcpay_connect', [$this, 'connect']);
        add_action('admin_post_hsrcpay_oauth_callback', [$this, 'callback']);
        add_action('admin_post_hsrcpay_disconnect', [$this, 'disconnect']);
        add_action('admin_post_hsrcpay_save', [$this, 'save']);
        add_filter('plugin_action_links_'.plugin_basename(HSRCPAY_WP_FILE), static function (array $links): array {
            array_unshift($links, '<a href="'.esc_url(self::url()).'">'.esc_html__('Settings', 'hsrcpay').'</a>');

            return $links;
        });
    }

    public static function url(): string
    {
        return admin_url('options-general.php?page='.self::SLUG);
    }

    public function connect(): void
    {
        $this->guard();
        check_admin_referer('hsrcpay_connect');
        // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the consent page is on the HSRC Pay dashboard, another host by design.
        wp_redirect($this->connection->authorizeUrl());
        exit;
    }

    public function callback(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to connect HSRC Pay.', 'hsrcpay'), 403);
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- an OAuth redirect from HSRC Pay; the one-time `state` (checked in Connection::complete) plays the nonce's role.
        $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
        $code = isset($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '';
        $error = isset($_GET['error']) ? sanitize_key(wp_unslash($_GET['error'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ('' !== $error || '' === $code) {
            $this->finish('error', 'access_denied' === $error ? __('Connection was cancelled.', 'hsrcpay') : __('HSRC Pay did not return an authorization code.', 'hsrcpay'));
        }
        try {
            $this->connection->complete($state, $code);
        } catch (ConnectionException $failure) {
            $this->finish('error', $failure->getMessage());
        }
        $this->finish('success', $this->syncWebhook(__('HSRC Pay is connected.', 'hsrcpay')));
    }

    public function disconnect(): void
    {
        $this->guard();
        check_admin_referer('hsrcpay_disconnect');
        $this->webhooks->removeAll();
        $this->connection->disconnect();
        $this->settings->clear();
        $this->finish('success', __('HSRC Pay is disconnected.', 'hsrcpay'));
    }

    public function save(): void
    {
        $this->guard();
        check_admin_referer('hsrcpay_save');
        $accountId = isset($_POST['account_id']) ? sanitize_text_field(wp_unslash($_POST['account_id'])) : '';
        $sandboxId = isset($_POST['sandbox_account_id']) ? sanitize_text_field(wp_unslash($_POST['sandbox_account_id'])) : '';
        $testMode = isset($_POST['test_mode']);

        if (!\in_array($accountId, $this->connection->grantedAccountIds(), true)) {
            $this->finish('error', __('Choose one of the accounts you connected.', 'hsrcpay'));
        }
        if ('' !== $sandboxId && !Settings::isSandboxAccountId($sandboxId)) {
            $this->finish('error', __('A sandbox account id starts with ac_test_.', 'hsrcpay'));
        }
        if ($testMode && '' === $sandboxId) {
            $this->finish('error', __('Test mode needs a sandbox account id.', 'hsrcpay'));
        }
        $this->settings->update(['account_id' => $accountId, 'sandbox_account_id' => $sandboxId, 'test_mode' => $testMode]);
        $this->finish('success', $this->syncWebhook(__('Settings saved.', 'hsrcpay')));
    }

    public function render(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            return;
        }
        $notice = get_transient(self::NOTICE.get_current_user_id());
        delete_transient(self::NOTICE.get_current_user_id());
        $settings = $this->settings->all();
        $connected = $this->connection->isConnected();

        echo '<div class="wrap"><h1>'.esc_html__('HSRC Pay', 'hsrcpay').'</h1>';
        if (\is_array($notice)) {
            printf('<div class="notice notice-%s"><p>%s</p></div>', 'error' === $notice['type'] ? 'error' : 'success', wp_kses_post((string) $notice['message']));
        }

        if (!$connected) {
            echo '<p>'.esc_html__('Connect this site to your HSRC Pay account. You approve the connection in the HSRC Pay dashboard; no API key is copied into WordPress.', 'hsrcpay').'</p>';
            $this->actionButton('hsrcpay_connect', __('Connect HSRC Pay', 'hsrcpay'), 'button-primary');
            echo '</div>';

            return;
        }

        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('hsrcpay_save');
        echo '<input type="hidden" name="action" value="hsrcpay_save" />';
        echo '<table class="form-table" role="presentation"><tbody>';

        echo '<tr><th scope="row"><label for="hsrcpay-account">'.esc_html__('Account', 'hsrcpay').'</label></th><td><select id="hsrcpay-account" name="account_id">';
        foreach ($this->connection->grantedAccountIds() as $accountId) {
            printf('<option value="%1$s"%2$s>%1$s</option>', esc_attr($accountId), selected($accountId, $settings['account_id'], false));
        }
        echo '</select></td></tr>';

        echo '<tr><th scope="row">'.esc_html__('Test mode', 'hsrcpay').'</th><td><label><input type="checkbox" name="test_mode" value="1"'.checked($settings['test_mode'], true, false).' /> '.esc_html__('Take payments in the sandbox', 'hsrcpay').'</label></td></tr>';

        echo '<tr><th scope="row"><label for="hsrcpay-sandbox">'.esc_html__('Sandbox account id', 'hsrcpay').'</label></th><td>';
        printf('<input id="hsrcpay-sandbox" class="regular-text code" name="sandbox_account_id" value="%s" placeholder="ac_test_..." />', esc_attr($settings['sandbox_account_id']));
        echo '<p class="description">'.esc_html__('The sandbox account of the account above, from the HSRC Pay dashboard.', 'hsrcpay').'</p></td></tr>';

        echo '<tr><th scope="row">'.esc_html__('Webhook endpoint', 'hsrcpay').'</th><td><code>'.esc_html(WebhookRegistrar::endpoint()).'</code>';
        echo '<p class="description">'.esc_html__('Registered at HSRC Pay automatically when you save.', 'hsrcpay').'</p></td></tr>';

        echo '</tbody></table>';
        submit_button(__('Save changes', 'hsrcpay'));
        echo '</form>';

        echo '<h2>'.esc_html__('Payment links', 'hsrcpay').'</h2><p>';
        printf(
            /* translators: %s: shortcode example */
            esc_html__('Add the "HSRC Pay payment button" block, or the shortcode %s, to any page.', 'hsrcpay'),
            '<code>['.esc_html(PaymentLinks::SHORTCODE).' id="pml_..." label="Pay now"]</code>',
        );
        echo '</p>';

        echo '<h2>'.esc_html__('Connection', 'hsrcpay').'</h2>';
        $this->actionButton('hsrcpay_disconnect', __('Disconnect', 'hsrcpay'), 'button-secondary');
        echo '</div>';
    }

    private function syncWebhook(string $message): string
    {
        try {
            $this->webhooks->ensure($this->settings->activeAccountId());
        } catch (\Throwable $error) {
            /* translators: %s: error message */
            return $message.' '.sprintf(__('The webhook could not be registered: %s', 'hsrcpay'), esc_html($error->getMessage()));
        }

        return $message;
    }

    private function actionButton(string $action, string $label, string $class): void
    {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field($action);
        printf('<input type="hidden" name="action" value="%s" />', esc_attr($action));
        submit_button($label, $class, 'submit', false);
        echo '</form>';
    }

    /** Capability check only: each handler verifies its own nonce inline, where WordPress coding standards look for it. */
    private function guard(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to manage HSRC Pay.', 'hsrcpay'), 403);
        }
    }

    private function finish(string $type, string $message): never
    {
        set_transient(self::NOTICE.get_current_user_id(), ['type' => $type, 'message' => $message], 60);
        wp_safe_redirect(self::url());
        exit;
    }
}
