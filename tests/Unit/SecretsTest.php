<?php

declare(strict_types=1);

namespace HsrcpayWp\Tests\Unit;

use HsrcpayWp\Connection\Secrets;
use HsrcpayWp\Settings;
use PHPUnit\Framework\TestCase;

final class SecretsTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $secrets = new Secrets(static fn (): string => 'salt-a');
        $stored = $secrets->encrypt('hsrt_secret');

        self::assertStringStartsWith('hsrcpay1:', $stored);
        self::assertStringNotContainsString('hsrt_secret', $stored);
        self::assertSame('hsrt_secret', $secrets->decrypt($stored));
    }

    public function testAnotherSaltOrGarbageReadsAsNull(): void
    {
        $stored = (new Secrets(static fn (): string => 'salt-a'))->encrypt('hsrt_secret');
        $other = new Secrets(static fn (): string => 'salt-b');

        self::assertNull($other->decrypt($stored));
        self::assertNull($other->decrypt('plain'));
        self::assertNull($other->decrypt('hsrcpay1:!!!'));
    }

    public function testSandboxAccountIds(): void
    {
        self::assertTrue(Settings::isSandboxAccountId('ac_test_abc123'));
        self::assertFalse(Settings::isSandboxAccountId('ac_abc123'));
        self::assertFalse(Settings::isSandboxAccountId('ac_test_'));
    }
}
