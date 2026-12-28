<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use NumberFormatter;
use RuntimeException;

/**
 * Centralized money normalization for all commerce packages.
 *
 * All monetary values are stored as integer minor units to avoid floating-point
 * precision issues. This class keeps already-normalized minor-unit values typed
 * as integers.
 */
final class MoneyNormalizer
{
    public static function checkedMinor(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (! is_string($value) || ! preg_match('/^[+-]?\d+$/D', $value)) {
            throw new InvalidArgumentException('Minor-unit amount must be an exact integer.');
        }

        return BigInteger::of($value)->toInt();
    }

    public static function addMinor(mixed $left, mixed $right): int
    {
        return BigInteger::of(self::checkedMinor($left))->plus(self::checkedMinor($right))->toInt();
    }

    /** @param  iterable<mixed>  $values */
    public static function sumMinor(iterable $values): int
    {
        $total = BigInteger::zero();

        foreach ($values as $value) {
            $total = $total->plus(self::checkedMinor($value));
        }

        return $total->toInt();
    }

    public static function subtractMinor(int $amount, int ...$deductions): int
    {
        $total = BigInteger::of($amount);

        foreach ($deductions as $deduction) {
            $total = $total->minus($deduction);
        }

        return $total->toInt();
    }

    public static function toCents(int $price): int
    {
        return $price;
    }

    /**
     * Convert cents to a decimal dollar amount.
     *
     * Display-only helper. Never use the result for persistence or
     * calculation — keep monetary math in integer minor units.
     *
     * @param  int  $cents  The amount in cents
     * @return float The amount in dollars (e.g., 1999 → 19.99)
     */
    public static function toDollars(int $cents): float
    {
        return $cents / 100;
    }

    /**
     * Format cents as a currency string.
     *
     * The decimal value is computed with exact integer math; only the final
     * handoff to the locale formatter (which takes a float) crosses into
     * floating point.
     *
     * @param  int  $cents  The amount in cents
     * @param  string  $currencyCode  ISO 4217 currency code
     * @param  string  $locale  Locale for formatting
     * @return string Formatted currency string
     */
    public static function format(int $cents, string $currencyCode = 'MYR', string $locale = 'en_US'): string
    {
        $formatter = new NumberFormatter($locale, NumberFormatter::CURRENCY);

        $formatted = self::formatCurrency($formatter, (float) self::toDecimalString($cents), $currencyCode);

        if (! is_string($formatted)) {
            throw new RuntimeException(sprintf(
                'Currency formatting failed for %s in locale %s: %s',
                $currencyCode,
                $locale,
                $formatter->getErrorMessage(),
            ));
        }

        return $formatted;
    }

    private static function formatCurrency(NumberFormatter $formatter, float $amount, string $currencyCode): mixed
    {
        return $formatter->formatCurrency($amount, $currencyCode);
    }

    public static function fromDecimal(string | int | float $amount, ?string $currency = null): int
    {
        $precision = $currency === null ? 2 : MoneyFormatter::precisionFor($currency);

        return BigDecimal::of((string) $amount)->toScale($precision, RoundingMode::HalfUp)->getUnscaledValue()->toInt();
    }

    public static function adjustPercentage(int $minor, string | int | float $percentage, bool $increase): int
    {
        $factor = BigDecimal::of(100);
        $rate = BigDecimal::of((string) $percentage);
        $factor = $increase ? $factor->plus($rate) : $factor->minus($rate);

        return BigDecimal::of($minor)->multipliedBy($factor)->dividedBy(100, 0, RoundingMode::HalfUp)->toInt();
    }

    public static function toDecimalString(int $minor, ?string $currency = null): string
    {
        $precision = $currency === null ? 2 : MoneyFormatter::precisionFor($currency);

        return (string) BigDecimal::ofUnscaledValue($minor, $precision);
    }
}
