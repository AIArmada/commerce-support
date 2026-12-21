<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Authorization;

use BackedEnum;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

final class FilamentGate
{
    public static function resolveUser(): ?Authorizable
    {
        $user = null;

        if (class_exists(Filament::class) && app()->bound('filament') && Filament::getCurrentPanel() !== null) {
            $user = Filament::auth()->user();
        } else {
            $user = Auth::user();
        }

        return $user instanceof Authorizable ? $user : null;
    }

    public static function allows(BackedEnum | string $ability, mixed $arguments = []): bool
    {
        return self::allowsFor(self::resolveUser(), $ability, $arguments);
    }

    public static function allowsFor(mixed $user, BackedEnum | string $ability, mixed $arguments = []): bool
    {
        if (! $user instanceof Authorizable) {
            return false;
        }

        return Gate::forUser($user)->allows(self::abilityValue($ability), $arguments);
    }

    /**
     * @param  list<BackedEnum|string>  $abilities
     */
    public static function allowsAny(array $abilities, mixed $arguments = []): bool
    {
        foreach ($abilities as $ability) {
            if (self::allows($ability, $arguments)) {
                return true;
            }
        }

        return false;
    }

    public static function authorize(BackedEnum | string $ability, mixed $arguments = []): Response
    {
        return Gate::forUser(self::resolveUser())->authorize(self::abilityValue($ability), $arguments);
    }

    private static function abilityValue(BackedEnum | string $ability): string
    {
        return $ability instanceof BackedEnum ? (string) $ability->value : $ability;
    }
}
