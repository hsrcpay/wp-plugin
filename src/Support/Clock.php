<?php

declare(strict_types=1);

namespace HsrcpayWp\Support;

/** The current time, injected so token expiry and lock timing can be fixed in tests. */
interface Clock
{
    /** Unix time in seconds. */
    public function now(): int;
}
