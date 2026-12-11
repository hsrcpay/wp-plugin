<?php

declare(strict_types=1);

namespace HsrcpayWp\Tests\Unit;

use HsrcpayWp\Support\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    /**
     * @return iterable<string, array{string|int|float, string, int}>
     */
    public static function amounts(): iterable
    {
        yield 'two digits' => ['123.45', 'TRY', 12345];
        yield 'whole' => ['10', 'USD', 1000];
        yield 'one decimal' => ['10.5', 'EUR', 1050];
        yield 'trailing zeros' => ['10.500', 'EUR', 1050];
        yield 'zero digits' => ['1500', 'JPY', 1500];
        yield 'three digits' => ['1.234', 'KWD', 1234];
        yield 'float' => [19.99, 'TRY', 1999];
        yield 'int' => [7, 'TRY', 700];
    }

    #[DataProvider('amounts')]
    public function testToMinor(string|int|float $amount, string $currency, int $minor): void
    {
        self::assertSame($minor, Money::toMinor($amount, $currency));
    }

    public function testToMajor(): void
    {
        self::assertSame('123.45', Money::toMajor(12345, 'TRY'));
        self::assertSame('0.05', Money::toMajor(5, 'TRY'));
        self::assertSame('1500', Money::toMajor(1500, 'JPY'));
        self::assertSame('1.234', Money::toMajor(1234, 'KWD'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalid(): iterable
    {
        yield 'negative' => ['-1.00', 'TRY'];
        yield 'text' => ['abc', 'TRY'];
        yield 'too precise' => ['1.005', 'TRY'];
        yield 'decimals on JPY' => ['1.5', 'JPY'];
    }

    #[DataProvider('invalid')]
    public function testRejects(string $amount, string $currency): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Money::toMinor($amount, $currency);
    }
}
