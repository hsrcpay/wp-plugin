<?php

declare(strict_types=1);

namespace HsrcpayWp\Connection;

use HsrcpayWp\Config;
use HsrcpayWp\Settings;
use HsrcpayWp\Support\Clock;
use HsrcpayWp\Vendor\Hsrcpay\Exception\ApiException;
use HsrcpayWp\Vendor\Hsrcpay\HsrcpayClient;
use HsrcpayWp\Vendor\Hsrcpay\OAuth\OAuth;
use HsrcpayWp\Vendor\Hsrcpay\OAuth\Pkce;

/**
 * The site's OAuth installation: connect (authorization code + PKCE under the plugin's fixed client id), API clients
 * with a fresh access token, and disconnect.
 */
final class Connection implements ApiClients
{
    /** Refresh this many seconds before the access token expires, so a call never starts with a dying token. */
    private const EXPIRY_MARGIN = 60;
    private const FLOW_TTL = 600;
    private const FLOW_TRANSIENT = 'hsrcpay_oauth_';
    private const LOCK_WAIT_STEPS = 20;
    private const LOCK_WAIT_MICROSECONDS = 250000;

    public function __construct(
        private readonly TokenStore $tokens,
        private readonly Settings $settings,
        private readonly Clock $clock,
    ) {
    }

    public function isConnected(): bool
    {
        return null !== $this->tokens->load();
    }

    /** @return list<string> */
    public function grantedAccountIds(): array
    {
        return $this->tokens->load()?->accountIds ?? [];
    }

    /** The admin-post URL the consent page returns to. Its origin is the site HSRC Pay shows and stores. */
    public static function redirectUri(): string
    {
        return admin_url('admin-post.php?action=hsrcpay_oauth_callback');
    }

    /**
     * Starts the flow: a PKCE pair and a state kept server-side for 10 minutes, then the consent page URL.
     */
    public function authorizeUrl(): string
    {
        $pkce = Pkce::generate();
        $state = bin2hex(random_bytes(16));
        set_transient(self::FLOW_TRANSIENT.$state, ['verifier' => $pkce->verifier, 'user_id' => get_current_user_id()], self::FLOW_TTL);

        return $this->oauth()->authorizeUrl(self::redirectUri(), $pkce->challenge, $state);
    }

    /**
     * Finishes the flow on the redirect. The state must be one this site issued to the same admin, and it is spent at
     * once, so a replayed redirect fails.
     *
     * @throws ConnectionException
     */
    public function complete(string $state, string $code): void
    {
        $key = self::FLOW_TRANSIENT.preg_replace('/[^a-f0-9]/', '', $state);
        $flow = get_transient($key);
        delete_transient($key);
        if (!\is_array($flow) || !\is_string($flow['verifier'] ?? null) || ($flow['user_id'] ?? null) !== get_current_user_id()) {
            throw new ConnectionException(esc_html__('The connection request expired or was not started here. Try again.', 'hsrcpay'));
        }

        try {
            $token = $this->oauth()->exchangeCode($code, $flow['verifier'], self::redirectUri());
        } catch (ApiException $error) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- ConnectionException::from() escapes the message.
            throw ConnectionException::from($error);
        }
        $this->store($token);

        $accounts = $this->grantedAccountIds();
        if (!\in_array($this->settings->all()['account_id'], $accounts, true)) {
            $this->settings->update(['account_id' => $accounts[0] ?? '']);
        }
    }

    /**
     * An API client with a valid access token, refreshing it first when it is about to expire.
     *
     * @throws ConnectionException when the site is not connected or the installation was revoked
     */
    public function client(): HsrcpayClient
    {
        $state = $this->tokens->load() ?? throw new ConnectionException(esc_html__('HSRC Pay is not connected.', 'hsrcpay'));
        if ($state->expiresAt - self::EXPIRY_MARGIN <= $this->clock->now()) {
            $state = $this->refresh();
        }

        return HsrcpayClient::withAccessToken($state->accessToken, self::clientOptions());
    }

    /** Revokes the installation at HSRC Pay (best effort) and forgets every credential on the site. */
    public function disconnect(): void
    {
        $state = $this->tokens->load();
        if (null !== $state) {
            try {
                $this->oauth()->revoke($state->refreshToken);
            } catch (\Throwable) {
                // The site forgets the tokens either way; the merchant can also remove the site in the dashboard.
            }
        }
        $this->tokens->clear();
    }

    /** @return array{base_url: string, timeout: float} */
    public static function clientOptions(): array
    {
        return ['base_url' => Config::apiBaseUrl(), 'timeout' => 20.0];
    }

    /**
     * Rotates the tokens under the lock. Another request may have rotated them while this one waited: then its new
     * tokens are used and the spent refresh token is never sent again.
     *
     * @throws ConnectionException
     */
    private function refresh(): ConnectionState
    {
        for ($step = 0; !$this->tokens->lock(); ++$step) {
            if ($step >= self::LOCK_WAIT_STEPS) {
                throw new ConnectionException(esc_html__('HSRC Pay is busy renewing its connection. Try again in a moment.', 'hsrcpay'));
            }
            usleep(self::LOCK_WAIT_MICROSECONDS);
        }

        try {
            $state = $this->tokens->load() ?? throw new ConnectionException(esc_html__('HSRC Pay is not connected.', 'hsrcpay'));
            if ($state->expiresAt - self::EXPIRY_MARGIN > $this->clock->now()) {
                return $state;
            }
            try {
                $token = $this->oauth()->refresh($state->refreshToken);
            } catch (ApiException $error) {
                if (400 === $error->status || 401 === $error->status) {
                    // invalid_grant: the installation was revoked (from the dashboard, or by token reuse).
                    $this->tokens->clear();
                    throw new ConnectionException(esc_html__('HSRC Pay was disconnected. Connect again in Settings > HSRC Pay.', 'hsrcpay'), $error);
                }
                throw ConnectionException::from($error);
            }

            return $this->store($token);
        } finally {
            $this->tokens->unlock();
        }
    }

    /**
     * @param array{installation_id: string, access_token: string, refresh_token: string, expires_in: int, accounts: list<array{account_id: string, ...}>, ...} $token
     */
    private function store(array $token): ConnectionState
    {
        $state = new ConnectionState(
            $token['installation_id'],
            $token['access_token'],
            $token['refresh_token'],
            $this->clock->now() + $token['expires_in'],
            array_column($token['accounts'], 'account_id'),
        );
        $this->tokens->save($state);

        return $state;
    }

    private function oauth(): OAuth
    {
        return new OAuth(Config::CLIENT_ID, null, self::clientOptions(), Config::dashboardUrl());
    }
}
