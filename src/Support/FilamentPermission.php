<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use AIArmada\Authz\Support\UserRoleChecker;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Auth;

final class FilamentPermission
{
    public static function hasAbility(string $ability): bool
    {
        return self::hasAbilityFor(self::resolveUser(), $ability);
    }

    public static function hasAbilityFor(mixed $user, string $ability): bool
    {
        if (! $user instanceof Authorizable) {
            return false;
        }

        if (self::isSuperAdmin($user)) {
            return true;
        }

        return $user->can($ability);
    }

    /**
     * @param  array<int, string>  $abilities
     */
    public static function hasAnyAbility(array $abilities): bool
    {
        foreach ($abilities as $ability) {
            if (self::hasAbility($ability)) {
                return true;
            }
        }

        return false;
    }

    private static function resolveUser(): mixed
    {
        return Filament::getCurrentPanel() !== null ? Filament::auth()->user() : Auth::user();
    }

    private static function isSuperAdmin(Authorizable $user): bool
    {
        $superAdminRole = config('authz.super_admin_role');

        if (! is_string($superAdminRole) || $superAdminRole === '' || ! method_exists($user, 'hasRole')) {
            return false;
        }

        return class_exists(UserRoleChecker::class) && UserRoleChecker::hasGlobalRole($user, $superAdminRole);
    }
}
