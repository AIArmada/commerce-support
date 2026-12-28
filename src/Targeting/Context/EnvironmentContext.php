<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Targeting\Context;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Environment-specific context for targeting evaluation.
 *
 * Encapsulates all environment/request data used in targeting rules:
 * - Channel (web, mobile, api, pos)
 * - Device type (desktop, mobile, tablet)
 * - Geographic data (country, region, city)
 * - Time and timezone
 * - Referrer and UTM parameters
 */
readonly class EnvironmentContext
{
    /**
     * @param  string  $channel  Sales channel
     * @param  string  $device  Device type
     * @param  string|null  $country  ISO country code
     * @param  string|null  $region  State/province
     * @param  string|null  $city  City name
     * @param  string  $timezone  Timezone identifier
     * @param  string|null  $referrer  Referrer URL
     * @param  string  $currency  ISO currency code
     * @param  string|null  $locale  User locale
     * @param  array<string, string|null>  $utm  UTM parameters
     * @param  array<string, mixed>  $metadata  Additional metadata
     */
    public function __construct(
        public string $channel = 'web',
        public string $device = 'desktop',
        public ?string $country = null,
        public ?string $region = null,
        public ?string $city = null,
        public string $timezone = 'UTC',
        public ?string $referrer = null,
        public string $currency = 'USD',
        public ?string $locale = null,
        public array $utm = [],
        public array $metadata = [],
    ) {}

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function fromRequest(?Request $request, array $metadata = []): self
    {
        return new self(
            channel: self::extractChannel($request, $metadata),
            device: self::extractDevice($request, $metadata),
            country: self::extractCountry($request, $metadata),
            region: self::extractRegion($request, $metadata),
            city: self::extractCity($request, $metadata),
            timezone: self::extractTimezone($request, $metadata),
            referrer: self::extractReferrer($request, $metadata),
            currency: $metadata['currency'] ?? config('app.currency', 'USD'),
            locale: $request !== null
                ? ($request->getPreferredLanguage() ?? config('app.locale', 'en'))
                : (isset($metadata['locale']) ? (string) $metadata['locale'] : null),
            utm: $request !== null ? self::extractUtm($request) : [],
            metadata: $metadata,
        );
    }

    public function getCurrentTime(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone);
    }

    public function isChannel(string $channel): bool
    {
        return $this->channel === $channel;
    }

    public function isDevice(string $device): bool
    {
        return $this->device === $device;
    }

    public function isMobile(): bool
    {
        return $this->device === 'mobile';
    }

    public function isDesktop(): bool
    {
        return $this->device === 'desktop';
    }

    public function isTablet(): bool
    {
        return $this->device === 'tablet';
    }

    public function isFromCountry(string $country): bool
    {
        return $this->country !== null
            && mb_strtoupper($this->country) === mb_strtoupper($country);
    }

    /** @param array<string> $countries */
    public function isFromAnyCountry(array $countries): bool
    {
        if ($this->country === null) {
            return false;
        }

        $upperCountry = mb_strtoupper($this->country);

        return in_array($upperCountry, array_map('strtoupper', $countries), true);
    }

    public function hasUtmSource(): bool
    {
        return ! empty($this->utm['source']);
    }

    public function getUtmSource(): ?string
    {
        return $this->utm['source'] ?? null;
    }

    public function getUtmMedium(): ?string
    {
        return $this->utm['medium'] ?? null;
    }

    public function getUtmCampaign(): ?string
    {
        return $this->utm['campaign'] ?? null;
    }

    public function getMetadata(string $key, mixed $default = null): mixed
    {
        return $this->metadata[$key] ?? $default;
    }

    /** @param array<string, mixed> $metadata */
    private static function extractChannel(?Request $request, array $metadata): string
    {
        if (isset($metadata['channel'])) {
            return (string) $metadata['channel'];
        }

        if ($request !== null && self::trustProxyHeaders()) {
            $channel = $request->header('X-Channel')
                ?? $request->header('X-Sales-Channel');

            if ($channel !== null) {
                return $channel;
            }
        }

        return 'web';
    }

    /** @param array<string, mixed> $metadata */
    private static function extractDevice(?Request $request, array $metadata): string
    {
        if (isset($metadata['device'])) {
            return (string) $metadata['device'];
        }

        if ($request === null) {
            return 'desktop';
        }

        $userAgent = $request->userAgent() ?? '';

        if (preg_match('/tablet|ipad/i', $userAgent)) {
            return 'tablet';
        }

        if (preg_match('/mobile|iphone|ipod|android|blackberry|opera mini|iemobile|wpdesktop/i', $userAgent)) {
            return 'mobile';
        }

        return 'desktop';
    }

    /** @param array<string, mixed> $metadata */
    private static function extractCountry(?Request $request, array $metadata): ?string
    {
        if (isset($metadata['country'])) {
            return (string) $metadata['country'];
        }

        if ($request !== null && self::trustProxyHeaders()) {
            $country = $request->header('CF-IPCountry')
                ?? $request->header('X-Country')
                ?? $request->header('X-Geo-Country');

            if ($country !== null) {
                return $country;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $metadata */
    private static function extractRegion(?Request $request, array $metadata): ?string
    {
        if (isset($metadata['region'])) {
            return (string) $metadata['region'];
        }

        if ($request !== null && self::trustProxyHeaders()) {
            $region = $request->header('CF-Region')
                ?? $request->header('X-Region')
                ?? $request->header('X-Geo-Region');

            if ($region !== null) {
                return $region;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $metadata */
    private static function extractCity(?Request $request, array $metadata): ?string
    {
        if (isset($metadata['city'])) {
            return (string) $metadata['city'];
        }

        if ($request !== null && self::trustProxyHeaders()) {
            $city = $request->header('CF-IPCity')
                ?? $request->header('X-City')
                ?? $request->header('X-Geo-City');

            if ($city !== null) {
                return $city;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $metadata */
    private static function extractTimezone(?Request $request, array $metadata): string
    {
        if (isset($metadata['timezone'])) {
            return (string) $metadata['timezone'];
        }

        if ($request !== null && self::trustProxyHeaders()) {
            $timezone = $request->header('X-Timezone');
            if ($timezone !== null) {
                return $timezone;
            }
        }

        return config('app.timezone', 'UTC');
    }

    /** @param array<string, mixed> $metadata */
    private static function extractReferrer(?Request $request, array $metadata): ?string
    {
        if (isset($metadata['referrer'])) {
            return (string) $metadata['referrer'];
        }

        if ($request === null) {
            return null;
        }

        $referer = $request->header('Referer');
        if ($referer !== null) {
            return $referer;
        }

        return null;
    }

    /**
     * @return array<string, string|null>
     */
    private static function extractUtm(Request $request): array
    {
        return [
            'source' => $request->query('utm_source'),
            'medium' => $request->query('utm_medium'),
            'campaign' => $request->query('utm_campaign'),
            'term' => $request->query('utm_term'),
            'content' => $request->query('utm_content'),
        ];
    }

    /**
     * Whether proxy/CDN-style headers (X-Channel, CF-IPCountry, X-Region,
     * X-City, X-Timezone, ...) may steer channel/geo/timezone resolution.
     *
     * These headers are trivially spoofable by shoppers unless a trusted
     * edge actually sets them, so they are ignored by default. Enable only
     * when the deployment guarantees the headers originate from trusted
     * infrastructure. Referer and UTM values are always untrusted hints.
     */
    private static function trustProxyHeaders(): bool
    {
        return (bool) config('commerce-support.targeting.trust_proxy_headers', false);
    }
}
