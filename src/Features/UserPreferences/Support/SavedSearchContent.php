<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\UserPreferences\Support;

use AIArmada\CommerceSupport\Features\UserPreferences\Api\NotificationCadence;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final readonly class SavedSearchContent
{
    /**
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    public static function validate(array $content): array
    {
        return Validator::make($content, [
            'name' => ['required', 'string', 'max:255'],
            'query' => ['nullable', 'string', 'max:255'],
            'filters' => ['nullable', 'array'],
            'meta' => ['nullable', 'array'],
            'radius_km' => ['nullable', 'integer', 'min:1', 'max:20000'],
            'lat' => ['nullable', 'required_with:radius_km', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:radius_km', 'numeric', 'between:-180,180'],
            'notify' => ['sometimes', 'required', Rule::enum(NotificationCadence::class)],
        ])->validate();
    }
}
