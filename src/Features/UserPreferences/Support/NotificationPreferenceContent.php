<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\UserPreferences\Support;

use AIArmada\CommerceSupport\Features\UserPreferences\Api\NotificationCadence;
use AIArmada\CommerceSupport\Features\UserPreferences\Api\NotificationChannel;
use BackedEnum;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final readonly class NotificationPreferenceContent
{
    private const string TIME_PATTERN = '/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/';

    /**
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    public static function validate(array $content): array
    {
        $validated = Validator::make($content, [
            'category' => ['nullable', 'string', 'max:255'],
            'channel' => ['required', 'string', Rule::enum(NotificationChannel::class)],
            'is_enabled' => ['sometimes', 'required', 'boolean'],
            'quiet_hours_start' => ['nullable', 'string', 'regex:' . self::TIME_PATTERN],
            'quiet_hours_end' => ['nullable', 'string', 'regex:' . self::TIME_PATTERN],
            'digest_frequency' => ['sometimes', 'required', Rule::enum(NotificationCadence::class)],
            'digest_delivery_time' => ['nullable', 'string', 'regex:' . self::TIME_PATTERN],
            'channels_ordering' => ['nullable', 'array'],
            'channels_ordering.*' => ['string', Rule::enum(NotificationChannel::class)],
            'fallback_channels' => ['nullable', 'array'],
            'fallback_channels.*' => ['string', Rule::enum(NotificationChannel::class)],
            'meta' => ['nullable', 'array'],
        ])->validate();

        foreach (['channel', 'digest_frequency'] as $key) {
            if (($validated[$key] ?? null) instanceof BackedEnum) {
                $validated[$key] = $validated[$key]->value;
            }
        }

        foreach (['channels_ordering', 'fallback_channels'] as $key) {
            if (isset($validated[$key]) && is_array($validated[$key])) {
                $validated[$key] = array_map(
                    static fn (mixed $value): mixed => $value instanceof BackedEnum ? $value->value : $value,
                    $validated[$key],
                );
            }
        }

        return $validated;
    }
}
