<?php

declare(strict_types=1);

namespace HsrcpayWp\Connection;

use HsrcpayWp\Support\Clock;

/**
 * Keeps the installation tokens in wp_options, encrypted, and serialises refreshes across PHP processes. A refresh
 * token works once and reusing it revokes the installation, so two requests must never refresh at the same time.
 */
final class TokenStore
{
    public const OPTION = 'hsrcpay_connection';
    private const LOCK_OPTION = 'hsrcpay_refresh_lock';
    /** A lock older than this belongs to a request that died. */
    private const LOCK_TTL = 30;

    public function __construct(
        private readonly Secrets $secrets,
        private readonly Clock $clock,
    ) {
    }

    public function load(): ?ConnectionState
    {
        wp_cache_delete(self::OPTION, 'options');
        $stored = get_option(self::OPTION);
        if (!\is_array($stored) || !isset($stored['installation_id'], $stored['access_token'], $stored['refresh_token'], $stored['expires_at'])) {
            return null;
        }
        $access = $this->secrets->decrypt((string) $stored['access_token']);
        $refresh = $this->secrets->decrypt((string) $stored['refresh_token']);
        if (null === $access || null === $refresh) {
            return null;
        }
        $accounts = isset($stored['account_ids']) && \is_array($stored['account_ids']) ? array_values(array_filter($stored['account_ids'], 'is_string')) : [];

        return new ConnectionState((string) $stored['installation_id'], $access, $refresh, (int) $stored['expires_at'], $accounts);
    }

    public function save(ConnectionState $state): void
    {
        update_option(self::OPTION, [
            'installation_id' => $state->installationId,
            'access_token' => $this->secrets->encrypt($state->accessToken),
            'refresh_token' => $this->secrets->encrypt($state->refreshToken),
            'expires_at' => $state->expiresAt,
            'account_ids' => $state->accountIds,
        ], false);
    }

    public function clear(): void
    {
        delete_option(self::OPTION);
        delete_option(self::LOCK_OPTION);
    }

    /**
     * Takes the refresh lock. `add_option` inserts a unique row, so only one process wins; a stale lock is taken over.
     */
    public function lock(): bool
    {
        $now = $this->clock->now();
        if (add_option(self::LOCK_OPTION, (string) $now, '', false)) {
            return true;
        }
        wp_cache_delete(self::LOCK_OPTION, 'options');
        $held = (int) get_option(self::LOCK_OPTION, '0');
        if ($now - $held < self::LOCK_TTL) {
            return false;
        }
        delete_option(self::LOCK_OPTION);

        return add_option(self::LOCK_OPTION, (string) $now, '', false);
    }

    public function unlock(): void
    {
        delete_option(self::LOCK_OPTION);
    }
}
