<?php

declare(strict_types=1);

namespace HsrcpayWp\Connection;

/** The site cannot reach HSRC Pay on behalf of the merchant. The message is safe to show to an admin. */
final class ConnectionException extends \RuntimeException
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
