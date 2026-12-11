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

    /** Wraps an SDK error; its message comes from the API, so it is escaped for display. */
    public static function from(\Throwable $error): self
    {
        return new self(esc_html($error->getMessage()), $error);
    }
}
