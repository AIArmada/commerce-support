<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use Akaunting\Money\Currency;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Shared money formatting helpers for all commerce packages.
 *
 * Monetary values should still be stored and aggregated in minor units,
 * but every user-facing money string should flow through this formatter.
 */
final class MoneyFormatter
{
    /**
     * @var array<string, string>
     */
    private const CURRENCY_ALIASES = [
        'RM' => 'MYR',
        '$' => 'USD',
        '€' => 'EUR',
        '£' => 'GBP',
        '¥' => 'JPY',
        'S$' => 'SGD',
        'A$' => 'AUD',
        'C$' => 'CAD',
    ];

    /**
     * @var array<string, string>
     */
    private const SYMBOL_OVERRIDES = [
        'SGD' => 'S$',
        'AUD' => 'A$',
        'CAD' => 'C$',
    ];

    public static function formatBasisPoints(int $basisPoints): string
    {
        $percentage = $basisPoints / 100;

        return mb_rtrim(mb_rtrim(number_format($percentage, 2), '0'), '.') . '%';
    }

    public static function formatMinor(int $amountInMinorUnits, ?string $currency = null, ?int $precision = null): string
    {
        $currency = self::normalizeCurrency($currency);

        return self::formatMinorWithScale(
            $amountInMinorUnits,
            self::precisionFor($currency),
            $currency,
            $precision,
        );
    }

    public static function formatMinorWithScale(
        int $amountInMinorUnits,
        int $minorUnitPrecision,
        ?string $currency = null,
        ?int $precision = null,
    ): string {
        $currency = self::normalizeCurrency($currency);
        $precision ??= $minorUnitPrecision;
        $decimal = self::decimalString($amountInMinorUnits, $minorUnitPrecision, $precision);

        return self::prefixSymbol(self::symbol($currency), $decimal);
    }

    public static function formatMinorWithCode(int $amountInMinorUnits, ?string $currency = null, ?int $precision = null): string
    {
        $currency = self::normalizeCurrency($currency);

        return self::decimalFromMinor($amountInMinorUnits, $currency, $precision) . ' ' . mb_strtoupper($currency);
    }

    public static function formatMajor(int $amountInMajorUnits, ?string $currency = null, ?int $precision = null): string
    {
        $currency = self::normalizeCurrency($currency);

        return self::prefixSymbol(self::symbol($currency), self::decimalFromMajor($amountInMajorUnits, $currency, $precision));
    }

    public static function majorToMinor(int $amountInMajorUnits, ?string $currency = null): int
    {
        $currency = self::normalizeCurrency($currency);

        return BigDecimal::of($amountInMajorUnits)->toScale(self::precisionFor($currency))->getUnscaledValue()->toInt();
    }

    public static function formatMajorWithCode(int $amountInMajorUnits, ?string $currency = null, ?int $precision = null): string
    {
        $currency = self::normalizeCurrency($currency);

        return self::decimalFromMajor($amountInMajorUnits, $currency, $precision) . ' ' . mb_strtoupper($currency);
    }

    public static function decimalFromMinor(int $amountInMinorUnits, ?string $currency = null, ?int $precision = null): string
    {
        $currency = self::normalizeCurrency($currency);
        $currencyPrecision = self::precisionFor($currency);
        $precision ??= $currencyPrecision;

        return self::decimalString($amountInMinorUnits, $currencyPrecision, $precision);
    }

    public static function decimalFromMajor(int $amountInMajorUnits, ?string $currency = null, ?int $precision = null): string
    {
        $currency = self::normalizeCurrency($currency);
        $precision ??= self::precisionFor($currency);

        return self::decimalString($amountInMajorUnits, 0, $precision);
    }

    public static function symbol(?string $currency = null): string
    {
        $currency = self::normalizeCurrency($currency);

        if (isset(self::SYMBOL_OVERRIDES[$currency])) {
            return self::SYMBOL_OVERRIDES[$currency];
        }

        $currencies = Currency::getCurrencies();
        $symbol = $currencies[$currency]['symbol'] ?? null;

        if (is_string($symbol) && $symbol !== '') {
            return $symbol;
        }

        $fallback = function_exists('currency_symbol')
            ? currency_symbol($currency)
            : mb_strtoupper($currency);

        if ($fallback === mb_strtoupper($currency)) {
            return $fallback . ' ';
        }

        return $fallback;
    }

    /** @return int<0, 18> */
    public static function precisionFor(?string $currency = null): int
    {
        $currency = self::normalizeCurrency($currency);
        $currencies = Currency::getCurrencies();
        $precision = $currencies[$currency]['precision'] ?? null;

        if (! is_int($precision)) {
            return 2;
        }

        if ($precision < 0 || $precision > 18) {
            throw new InvalidArgumentException('Money precision must be between 0 and 18.');
        }

        return $precision;
    }

    public static function normalizeCurrency(?string $currency): string
    {
        $normalized = mb_strtoupper(mb_trim($currency ?? ''));

        if ($normalized === '') {
            $normalized = (string) config('commerce-support.currency.default', 'MYR');
            $normalized = mb_strtoupper(mb_trim($normalized));
        }

        return self::CURRENCY_ALIASES[$normalized] ?? $normalized;
    }

    private static function prefixSymbol(string $symbol, string $decimal): string
    {
        if (str_starts_with($decimal, '-')) {
            return '-' . $symbol . mb_substr($decimal, 1);
        }

        return $symbol . $decimal;
    }

    private static function decimalString(int $minor, int $fromPrecision, int $displayPrecision): string
    {
        if ($fromPrecision < 0 || $fromPrecision > 18 || $displayPrecision < 0 || $displayPrecision > 18) {
            throw new InvalidArgumentException('Money precision must be between 0 and 18.');
        }

        $decimal = BigDecimal::ofUnscaledValue($minor, $fromPrecision)->toScale($displayPrecision, RoundingMode::HalfUp);
        $parts = explode('.', (string) $decimal->abs(), 2);
        $whole = strrev(implode(',', mb_str_split(strrev($parts[0]), 3)));

        return ($decimal->isNegative() ? '-' : '') . $whole . (isset($parts[1]) ? '.' . $parts[1] : '');
    }
}
