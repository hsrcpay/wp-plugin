<?php

declare(strict_types=1);

namespace HsrcpayWp\Connection;

/**
 * What the site holds about its connection,decrypted. Stored by `TokenStore`.
 */
final class ConnectionState
{
    /**
     * @param list<string> $accountIds live accounts the merchant granted, in the order the API listed them
     */
    public function __construct(
        public readonly string $connectionId,
        public readonly string $accessToken,
        public readonly string $refreshToken,
        /** Unix time the access token stops working. */
        public readonly int $expiresAt,
        public readonly array $accountIds,
    ) {
    }
}
