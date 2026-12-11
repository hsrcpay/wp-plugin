<?php

declare(strict_types=1);

namespace HsrcpayWp\Connection;

/**
 * Encrypts tokens and webhook secrets before they go into wp_options, with a key derived from the site's auth salt.
 * A database dump alone then reveals no credential. Changing the salts makes stored secrets unreadable: the merchant
 * reconnects.
 */
final class Secrets
{
    private const PREFIX = 'hsrcpay1:';

    /**
     * @param \Closure(): string $salt read on first use: `wp_salt` is pluggable and not defined yet while plugins load
     */
    public function __construct(private readonly \Closure $salt)
    {
    }

    public static function forSite(): self
    {
        return new self(static fn (): string => wp_salt('auth'));
    }

    public function encrypt(string $plain): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX.base64_encode($nonce.sodium_crypto_secretbox($plain, $nonce, $this->key()));
    }

    /** Null when the value was not written by `encrypt` with the current salt. */
    public function decrypt(string $stored): ?string
    {
        if (!str_starts_with($stored, self::PREFIX)) {
            return null;
        }
        $raw = base64_decode(substr($stored, \strlen(self::PREFIX)), true);
        if (false === $raw || \strlen($raw) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(
            substr($raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key(),
        );

        return false === $plain ? null : $plain;
    }

    private function key(): string
    {
        return sodium_crypto_generichash('hsrcpay-wp-secrets|'.($this->salt)(), '', \SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }
}
