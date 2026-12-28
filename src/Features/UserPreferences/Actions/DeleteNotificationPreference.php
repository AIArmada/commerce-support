<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\UserPreferences\Actions;

use AIArmada\CommerceSupport\Features\UserPreferences\Models\NotificationPreference;
use AIArmada\CommerceSupport\Support\ModelLockKeys;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

final readonly class DeleteNotificationPreference
{
    public function execute(Model & Authenticatable $user, string $id): bool
    {
        $preferenceModel = new NotificationPreference;

        if (! $user->exists || $user->getConnection() !== $preferenceModel->getConnection()) {
            throw new InvalidArgumentException('User must be persisted.');
        }

        $keys = ModelLockKeys::normalize($preferenceModel, [$id]);

        if ($keys === null) {
            throw (new ModelNotFoundException)->setModel(NotificationPreference::class, [$id]);
        }

        return NotificationPreference::query()->whereMorphedTo('user', $user)->whereKey($keys[0])->firstOrFail()->delete() === true;
    }
}
