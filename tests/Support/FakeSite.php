<?php

declare(strict_types=1);

namespace HsrcpayWp\Tests\Support;

/** What the fake WordPress functions read and write. */
final class FakeSite
{
    /** @var array<string, mixed> */
    public static array $options = [];
    /** @var array<int, array<string, mixed>> */
    public static array $userMeta = [];
    /** @var array<int, \WC_Order> */
    public static array $orders = [];
    /** @var list<array<string, mixed>> */
    public static array $refunds = [];
    /** @var list<string> */
    public static array $log = [];

    public static function reset(): void
    {
        self::$options = self::$userMeta = self::$orders = self::$refunds = self::$log = [];
    }
}
