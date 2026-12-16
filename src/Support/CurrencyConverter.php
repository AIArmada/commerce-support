<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use AIArmada\CommerceSupport\Contracts\ExchangeRateProvider;
use AIArmada\CommerceSupport\Contracts\ExchangeRateTableProvider;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\Exception\IntegerOverflowException;
use Brick\Math\RoundingMode;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Reporting-only currency conversion in integer minor units.
 *
 * Converted totals are approximations for display and aggregation; they must
 * never drive balances, payouts, or any other money movement. Totals refuse
 * partial conversion: when any leg lacks a rate the whole total is null so
 * callers show a per-currency breakdown instead of a misleading number.
 */
final class CurrencyConverter
{
    public function __construct(private readonly ExchangeRateProvider $rates) {}

    public function forReport(): self
    {
        return $this->rates instanceof ExchangeRateTableProvider ? new self($this->rates->snapshot()) : $this;
    }

    public function baseCurrency(): string
    {
        return $this->rates->baseCurrency();
    }

    public function convertMinor(int $amountMinor, string $from, string $to, ?DateTimeInterface $asOf = null): ?int
    {
        return $this->minorResult($amountMinor, $from, $to, $asOf)['amount_minor'];
    }

    /** @return array{amount_minor: int|null, failure: 'rate_unavailable'|'numeric_limit'|null} */
    private function minorResult(int $amountMinor, string $from, string $to, ?DateTimeInterface $asOf): array
    {
        $from = MoneyFormatter::normalizeCurrency($from);
        $to = MoneyFormatter::normalizeCurrency($to);

        if ($from === $to) {
            return ['amount_minor' => $amountMinor, 'failure' => null];
        }

        $rate = $this->rates->rate($from, $to, $asOf);

        if ($rate === null || ! is_finite($rate) || $rate <= 0) {
            return ['amount_minor' => null, 'failure' => 'rate_unavailable'];
        }

        $amount = self::convertAtRate($amountMinor, $from, $to, $rate);

        return ['amount_minor' => $amount, 'failure' => $amount === null ? 'numeric_limit' : null];
    }

    public static function convertAtRate(int $amountMinor, string $from, string $to, float $rate): ?int
    {
        if (! is_finite($rate) || $rate <= 0) {
            return null;
        }

        $from = MoneyFormatter::normalizeCurrency($from);
        $to = MoneyFormatter::normalizeCurrency($to);

        if ($from === $to) {
            return $amountMinor;
        }

        $sourcePrecision = MoneyFormatter::precisionFor($from);
        $targetPrecision = MoneyFormatter::precisionFor($to);
        $amount = BigDecimal::ofUnscaledValue($amountMinor, $sourcePrecision);

        try {
            return $amount->multipliedBy((string) $rate)
                ->toScale($targetPrecision, RoundingMode::HalfUp)
                ->getUnscaledValue()
                ->toInt();
        } catch (IntegerOverflowException) {
            return null;
        }
    }

    /**
     * Provenance label for a converted total: which currency, which rate
     * date, and which provider produced the rates.
     *
     * @param  list<string>  $sourceCurrencies
     * @return array{currency: string, as_of: string|null, source: string|null, rate_dates: array<string, string|null>|null}
     */
    public function conversionDisclosure(string $currency, array $sourceCurrencies, ?DateTimeInterface $asOf = null): array
    {
        return [
            'currency' => MoneyFormatter::normalizeCurrency($currency),
            'as_of' => $asOf?->format('Y-m-d'),
            'source' => $this->rates instanceof ExchangeRateTable
                ? $this->rates->source
                : ($this->rates instanceof ExchangeRateTableProvider ? null : class_basename($this->rates)),
            'rate_dates' => $this->rates instanceof ExchangeRateTable
                ? $this->rates->rateDates($sourceCurrencies, $currency, $asOf)
                : null,
        ];
    }

    /**
     * @param  array<string, int>  $amountsByCurrency
     */
    public function totalMinor(array $amountsByCurrency, ?string $to = null, ?DateTimeInterface $asOf = null): ?int
    {
        return $this->totalMinorResult($amountsByCurrency, $to, $asOf)['amount_minor'];
    }

    /**
     * @param  array<string, int>  $amountsByCurrency
     * @return array{amount_minor: int|null, failure: 'rate_unavailable'|'numeric_limit'|'invalid_amount'|null}
     */
    public function totalMinorResult(array $amountsByCurrency, ?string $to = null, ?DateTimeInterface $asOf = null): array
    {
        $converter = $this->forReport();
        $to ??= $converter->baseCurrency();
        $total = BigInteger::zero();

        try {
            foreach ($amountsByCurrency as $currency => $amountMinor) {
                $result = $converter->minorResult(MoneyNormalizer::checkedMinor($amountMinor), (string) $currency, $to, $asOf);

                if ($result['amount_minor'] === null) {
                    return $result;
                }

                $total = $total->plus($result['amount_minor']);
            }

            return ['amount_minor' => $total->toInt(), 'failure' => null];
        } catch (IntegerOverflowException) {
            return ['amount_minor' => null, 'failure' => 'numeric_limit'];
        } catch (InvalidArgumentException) {
            return ['amount_minor' => null, 'failure' => 'invalid_amount'];
        }
    }
}
