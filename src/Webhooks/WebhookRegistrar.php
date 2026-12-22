<?php

declare(strict_types=1);

namespace HsrcpayWp\Webhooks;

use HsrcpayWp\Config;
use HsrcpayWp\Connection\ApiClients;
use HsrcpayWp\Connection\Secrets;

/**
 * One HSRC Pay webhook per account the site uses (live and sandbox), pointing at this site's REST endpoint. Their
 * signing secrets are kept encrypted, keyed by account id.
 */
final class WebhookRegistrar
{
    public const OPTION = 'hsrcpay_webhooks';

    public function __construct(
        private readonly ApiClients $connection,
        private readonly Secrets $secrets,
    ) {
    }

    public static function endpoint(): string
    {
        return rest_url(WebhookController::NAMESPACE.WebhookController::ROUTE);
    }

    /**
     * Creates the webhook of `$accountId`, or updates its events when this plugin version needs others. HSRC Pay only delivers to https,
     * so a plain-http site (local development) gets none.
     *
     * @throws \Throwable when the API refuses
     */
    public function ensure(string $accountId): bool
    {
        if ('' === $accountId || !str_starts_with(self::endpoint(), 'https://')) {
            return false;
        }
        $stored = $this->stored();
        if (isset($stored[$accountId]) && Config::WEBHOOK_EVENTS === $stored[$accountId]['events']) {
            return true;
        }
        $client = $this->connection->client();
        if (isset($stored[$accountId])) {
            $client->webhooks->update($stored[$accountId]['id'], ['enabled_events' => Config::WEBHOOK_EVENTS]);
            $stored[$accountId]['events'] = Config::WEBHOOK_EVENTS;
            update_option(self::OPTION, $stored, false);

            return true;
        }
        $webhook = $client->webhooks->create([
            'account_id' => $accountId,
            'endpoint' => self::endpoint(),
            'enabled_events' => Config::WEBHOOK_EVENTS,
        ]);
        $secret = $client->webhooks->secret($webhook['id'])['secret'];
        $stored[$accountId] = ['id' => $webhook['id'], 'secret' => $this->secrets->encrypt($secret), 'events' => Config::WEBHOOK_EVENTS];
        update_option(self::OPTION, $stored, false);

        return true;
    }

    /** The signing secret of `$accountId`'s webhook, or null when this site registered none there. */
    public function secretFor(string $accountId): ?string
    {
        $entry = $this->stored()[$accountId] ?? null;

        return null === $entry ? null : $this->secrets->decrypt($entry['secret']);
    }

    /** Deletes every webhook of this site at HSRC Pay (best effort) and forgets them. Runs before disconnect. */
    public function removeAll(): void
    {
        $stored = $this->stored();
        if ([] !== $stored) {
            try {
                $client = $this->connection->client();
                foreach ($stored as $entry) {
                    try {
                        $client->webhooks->delete($entry['id']);
                    } catch (\Throwable) {
                        // Already gone, or the account was removed from the installation.
                    }
                }
            } catch (\Throwable) {
                // Not connected any more: revoking the installation stops the deliveries' authority anyway.
            }
        }
        delete_option(self::OPTION);
    }

    /**
     * @return array<string, array{id: string, secret: string, events: list<string>}>
     */
    private function stored(): array
    {
        $stored = get_option(self::OPTION, []);
        if (!\is_array($stored)) {
            return [];
        }
        $valid = [];
        foreach ($stored as $accountId => $entry) {
            if (\is_string($accountId) && \is_array($entry) && \is_string($entry['id'] ?? null) && \is_string($entry['secret'] ?? null)) {
                $events = \is_array($entry['events'] ?? null) ? array_values(array_filter($entry['events'], 'is_string')) : [];
                $valid[$accountId] = ['id' => $entry['id'], 'secret' => $entry['secret'], 'events' => $events];
            }
        }
        ksort($valid);

        return $valid;
    }
}
