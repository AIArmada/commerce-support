<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Throwable;

class UserDateTimeFormatter
{
    public static function resolveTimezone(?Request $request = null): string
    {
        return UserTimezoneResolver::resolve($request);
    }

    public static function format(
        CarbonInterface | string | null $dateTime,
        string $format = 'h:i A',
        ?Request $request = null,
        ?string $timezone = null,
    ): string {
        $resolved = self::resolveDateTime($dateTime);

        if ($resolved === null) {
            return '';
        }

        return $resolved->copy()->timezone($timezone ?? self::resolveTimezone($request))->format($format);
    }

    public static function translatedFormat(
        CarbonInterface | string | null $dateTime,
        string $format = 'l, j F Y',
        ?Request $request = null,
        ?string $timezone = null,
    ): string {
        $resolved = self::resolveDateTime($dateTime);

        if ($resolved === null) {
            return '';
        }

        return $resolved->copy()
            ->timezone($timezone ?? self::resolveTimezone($request))
            ->locale(app()->getLocale())
            ->translatedFormat($format);
    }

    private static function resolveDateTime(CarbonInterface | string | null $dateTime): ?CarbonInterface
    {
        if ($dateTime instanceof CarbonInterface) {
            return $dateTime;
        }

        if (! is_string($dateTime) || mb_trim($dateTime) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($dateTime);
        } catch (Throwable) {
            return null;
        }
    }

    public static function userNow(?Request $request = null): CarbonInterface
    {
        return now(self::resolveTimezone($request));
    }

    public static function parseUserDateToUtc(
        mixed $value,
        bool $endOfDay = false,
        ?Request $request = null,
    ): ?CarbonInterface {
        if (! is_string($value) || mb_trim($value) === '') {
            return null;
        }

        try {
            $parsed = CarbonImmutable::parse($value, self::resolveTimezone($request));
        } catch (Throwable) {
            return null;
        }

        return ($endOfDay ? $parsed->endOfDay() : $parsed->startOfDay())->utc();
    }
}
