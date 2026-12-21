<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Policies;

use AIArmada\CommerceSupport\Authorization\PermissionKey;
use Illuminate\Contracts\Auth\Access\Authorizable;

trait AuthorizesModelPermissions
{
    protected function hasModelPermission(mixed $user, string $modelClass, string $action): bool
    {
        return $user instanceof Authorizable && $user->can(PermissionKey::forModel($modelClass, $action));
    }
}
