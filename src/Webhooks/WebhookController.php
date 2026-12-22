<?php

declare(strict_types=1);

namespace HsrcpayWp\Webhooks;

use HsrcpayWp\Vendor\Hsrcpay\Exception\HsrcpayException;
use HsrcpayWp\Vendor\Hsrcpay\Exception\WebhookSignatureException;
use HsrcpayWp\Vendor\Hsrcpay\Webhook;

/**
 * `POST /wp-json/hsrcpay/v1/webhook`: checks the signature with the secret of the account the event names, then
 * hands the event to WordPress actions:
 *
 * - `hsrcpay_webhook_event` with the event (an array: `id`, `event`, `data`, ...), for every event
 * - `hsrcpay_webhook_{type}`, for example `hsrcpay_webhook_checkout_session.captured`
 *
 * Deliveries are retried; listeners must be idempotent (dedupe on `$event['id']`).
 */
final class WebhookController
{
    public const NAMESPACE = 'hsrcpay/v1';
    public const ROUTE = '/webhook';

    public function __construct(private readonly WebhookRegistrar $registrar)
    {
    }

    public function register(): void
    {
        register_rest_route(self::NAMESPACE, self::ROUTE, [
            'methods' => 'POST',
            'callback' => [$this, 'handle'],
            // Authenticated by the HMAC signature, not by a WordPress user.
            'permission_callback' => '__return_true',
        ]);
    }

    public function handle(\WP_REST_Request $request): \WP_REST_Response
    {
        $payload = $request->get_body();
        $decoded = json_decode($payload, true);
        $accountId = \is_array($decoded) && \is_array($decoded['metadata'] ?? null) && \is_string($decoded['metadata']['accountId'] ?? null)
            ? $decoded['metadata']['accountId']
            : '';
        $secret = '' === $accountId ? null : $this->registrar->secretFor($accountId);
        if (null === $secret) {
            return new \WP_REST_Response(['received' => false, 'error' => 'unknown_account'], 400);
        }

        try {
            $event = Webhook::constructEvent($payload, $request->get_header('x_hsrcpay_signature'), $secret);
        } catch (WebhookSignatureException) {
            return new \WP_REST_Response(['received' => false, 'error' => 'invalid_signature'], 400);
        } catch (HsrcpayException) {
            return new \WP_REST_Response(['received' => false, 'error' => 'invalid_payload'], 400);
        }

        try {
            do_action('hsrcpay_webhook_event', $event);
            if (\is_string($event['event'] ?? null)) {
                do_action('hsrcpay_webhook_'.$event['event'], $event);
            }
        } catch (\Throwable $error) {
            // A 500 makes HSRC Pay retry the delivery later.
            return new \WP_REST_Response(['received' => false, 'error' => 'handler_failed'], 500);
        }

        return new \WP_REST_Response(['received' => true], 200);
    }
}
