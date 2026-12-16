<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use AIArmada\CommerceSupport\Contracts\ExchangeRateTableProvider;
use AIArmada\CommerceSupport\Settings\ExchangeRateSettings;
use DateTimeInterface;
use Throwable;

/**
 * Runtime-managed exchange rates with static config fallback.
 *
 * Reads the `commerce-exchange-rates` settings group (managed through the
 * Filament adapter) and falls back to `ConfigExchangeRateProvider` when
 * settings are unmigrated or unavailable, so standalone installs and
 * config-driven deployments keep working unchanged. Settings resolve
 * per call so long-lived workers always see current values.
 */
final class SettingsExchangeRateProvider implements ExchangeRateTableProvider
{
    public function baseCurrency(): string
    {
        return $this->snapshot()->baseCurrency();
    }

    public function rate(string $from, string $to, ?DateTimeInterface $asOf = null): ?float
    {
        return $this->snapshot()->rate($from, $to, $asOf);
    }

    public function snapshot(): ExchangeRateTable
    {
        try {
            $settings = app(ExchangeRateSettings::class);

            return new ExchangeRateTable($settings->base, $settings->rates, $settings->history, class_basename(self::class));
        } catch (Throwable) {
            return (new ConfigExchangeRateProvider)->snapshot();
        }
    }
}
