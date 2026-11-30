<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Settings;

use Spatie\LaravelSettings\Settings;

class ExchangeRateSettings extends Settings
{
    /**
     * Reporting base currency (ISO 4217 code).
     */
    public string $base;

    /**
     * Units per one base unit, e.g. ['MYR' => 4.7] with base USD.
     *
     * @phpstan-var array<string, float>
     */
    public array $rates;

    /**
     * Dated snapshots overlaying current rates for historical conversion.
     *
     * @phpstan-var array<string, array<string, float>>
     */
    public array $history;

    public static function group(): string
    {
        return 'commerce-exchange-rates';
    }
}
