<?php

declare(strict_types=1);

namespace HsrcpayWp\Support;

/** Converts shop amounts (decimal strings in major units) to the API's integer minor units and back. */
final class Money
{
    /** ISO 4217 currencies whose minor unit is not 2 digits. */
    private const DIGITS = [
        'BIF' => 0, 'CLP' => 0, 'DJF' => 0, 'GNF' => 0, 'ISK' => 0, 'JPY' => 0, 'KMF' => 0, 'KRW' => 0, 'PYG' => 0,
        'RWF' => 0, 'UGX' => 0, 'UYI' => 0, 'VND' => 0, 'VUV' => 0, 'XAF' => 0, 'XOF' => 0, 'XPF' => 0,
        'BHD' => 3, 'IQD' => 3, 'JOD' => 3, 'KWD' => 3, 'LYD' => 3, 'OMR' => 3, 'TND' => 3,
    ];

    private function __construct()
    {
    }

    public static function digits(string $currency): int
    {
        return self::DIGITS[strtoupper($currency)] ?? 2;
    }

    /**
     * `"123.45"` TRY is `12345`. Works on the decimal string, so no float rounding creeps in.
     *
     * @throws \InvalidArgumentException on a negative or malformed amount, or more decimals than the currency has
     */
    public static function toMinor(string|int|float $amount, string $currency): int
    {
        $digits = self::digits($currency);
        $text = \is_float($amount) ? number_format($amount, $digits, '.', '') : trim((string) $amount);
        if (1 !== preg_match('/^(\d+)(?:\.(\d+))?$/', $text, $parts)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- internal error, logged and never printed; this class runs without WordPress in tests.
            throw new \InvalidArgumentException("Invalid amount: {$text}");
        }
        $fraction = rtrim($parts[2] ?? '', '0');
        if (\strlen($fraction) > $digits) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- internal error, logged and never printed; this class runs without WordPress in tests.
            throw new \InvalidArgumentException("{$text} has more decimals than {$currency} allows");
        }

        return (int) ($parts[1].str_pad($fraction, $digits, '0'));
    }

    /** `12345` TRY is `"123.45"`. */
    public static function toMajor(int $minor, string $currency): string
    {
        $digits = self::digits($currency);
        if (0 === $digits) {
            return (string) $minor;
        }
        $padded = str_pad((string) abs($minor), $digits + 1, '0', \STR_PAD_LEFT);

        return ($minor < 0 ? '-' : '').substr($padded, 0, -$digits).'.'.substr($padded, -$digits);
    }
}
