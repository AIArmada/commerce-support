<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use AIArmada\CommerceSupport\Contracts\ExchangeRateProvider;
use DateTimeInterface;

final readonly class ExchangeRateTable implements ExchangeRateProvider
{
    /**
     * @param  array<string, mixed>  $rates
     * @param  array<string, mixed>  $history
     */
    public function __construct(
        private string $base,
        private array $rates,
        private array $history,
        public string $source,
    ) {}

    public function baseCurrency(): string
    {
        return MoneyFormatter::normalizeCurrency($this->base);
    }

    public function rate(string $from, string $to, ?DateTimeInterface $asOf = null): ?float
    {
        return ExchangeRateResolver::rate($this->baseCurrency(), $this->rates, $this->history, $from, $to, $asOf);
    }

    /**
     * @param  list<string>  $currencies
     * @return array<string, string|null>
     */
    public function rateDates(array $currencies, string $to, ?DateTimeInterface $asOf): array
    {
        $dates = ExchangeRateResolver::effectiveRates($this->rates, $this->history, $asOf)['dates'];
        $required = [];
        $to = MoneyFormatter::normalizeCurrency($to);

        foreach ($currencies as $currency) {
            $from = MoneyFormatter::normalizeCurrency($currency);

            if ($from === $to) {
                continue;
            }

            foreach ([$from, $to] as $code) {
                if ($code !== $this->baseCurrency() && array_key_exists($code, $dates)) {
                    $required[$code] = $dates[$code];
                }
            }
        }

        ksort($required);

        return $required;
    }
}
