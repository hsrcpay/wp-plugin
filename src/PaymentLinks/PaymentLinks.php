<?php

declare(strict_types=1);

namespace HsrcpayWp\PaymentLinks;

use HsrcpayWp\Config;
use HsrcpayWp\Connection\Connection;
use HsrcpayWp\Connection\ConnectionException;
use HsrcpayWp\Settings;
use HsrcpayWp\Vendor\Hsrcpay\Enum\PaymentLinkStatus;

/**
 * Payment links on any WordPress site: the `[hsrcpay_payment_link]` shortcode and the "HSRC Pay payment button"
 * block. Both render a plain link to HSRC Pay's public opener (`<api>/pml/<id>`), which starts a hosted checkout, so a
 * visitor's click needs no server call and no credential on the page.
 */
final class PaymentLinks
{
    public const SHORTCODE = 'hsrcpay_payment_link';

    public function __construct(
        private readonly Connection $connection,
        private readonly Settings $settings,
    ) {
    }

    public function register(): void
    {
        add_shortcode(self::SHORTCODE, [$this, 'shortcode']);
        register_block_type(HSRCPAY_WP_DIR.'blocks/payment-link', ['render_callback' => [$this, 'renderBlock']]);
        add_action('rest_api_init', function (): void {
            register_rest_route('hsrcpay/v1', '/payment-links', [
                'methods' => 'GET',
                'callback' => [$this, 'listForEditor'],
                'permission_callback' => static fn (): bool => current_user_can('edit_posts'),
            ]);
        });
    }

    /**
     * `[hsrcpay_payment_link id="pml_..." label="Pay now"]`
     *
     * @param array<string, string>|string $attributes
     */
    public function shortcode(array|string $attributes): string
    {
        $attributes = shortcode_atts(['id' => '', 'label' => ''], \is_array($attributes) ? $attributes : [], self::SHORTCODE);

        return $this->button((string) $attributes['id'], (string) $attributes['label']);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function renderBlock(array $attributes): string
    {
        return $this->button(
            \is_string($attributes['linkId'] ?? null) ? $attributes['linkId'] : '',
            \is_string($attributes['label'] ?? null) ? $attributes['label'] : '',
            get_block_wrapper_attributes(),
        );
    }

    /** The account's active payment links, for the block's picker. */
    public function listForEditor(): \WP_REST_Response
    {
        try {
            $page = $this->connection->client()->paymentLinks->list(['account_id' => $this->settings->activeAccountId(), 'limit' => 100]);
        } catch (ConnectionException $error) {
            return new \WP_REST_Response(['message' => $error->getMessage()], 409);
        } catch (\Throwable) {
            return new \WP_REST_Response(['message' => __('HSRC Pay could not list your payment links.', 'hsrcpay')], 502);
        }
        $links = [];
        foreach ($page->data as $link) {
            if (PaymentLinkStatus::ACTIVE === $link['status']) {
                $links[] = ['id' => $link['id'], 'name' => $link['name'], 'currency' => $link['currency']];
            }
        }

        return new \WP_REST_Response($links, 200);
    }

    public static function url(string $linkId): string
    {
        return Config::apiBaseUrl().'/pml/'.rawurlencode($linkId);
    }

    private function button(string $linkId, string $label, string $wrapper = ''): string
    {
        $linkId = trim($linkId);
        if (1 !== preg_match('/^[A-Za-z0-9_]{1,128}$/', $linkId)) {
            return current_user_can('edit_posts')
                ? '<p class="hsrcpay-payment-link-error">'.esc_html__('HSRC Pay: choose a payment link.', 'hsrcpay').'</p>'
                : '';
        }
        $label = '' !== trim($label) ? $label : __('Pay now', 'hsrcpay');

        return \sprintf(
            '<div %s><a class="wp-element-button hsrcpay-payment-link" href="%s" rel="nofollow">%s</a></div>',
            '' !== $wrapper ? $wrapper : 'class="hsrcpay-payment-link-wrapper"',
            esc_url(self::url($linkId)),
            esc_html($label),
        );
    }
}
