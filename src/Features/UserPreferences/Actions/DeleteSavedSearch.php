<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\UserPreferences\Actions;

use AIArmada\CommerceSupport\Features\UserPreferences\Models\SavedSearch;
use AIArmada\CommerceSupport\Support\ModelLockKeys;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

final readonly class DeleteSavedSearch
{
    public function execute(Model & Authenticatable $user, string $id): bool
    {
        $searchModel = new SavedSearch;

        if (! $user->exists || $user->getConnection() !== $searchModel->getConnection()) {
            throw new InvalidArgumentException('User must be persisted.');
        }

        $keys = ModelLockKeys::normalize($searchModel, [$id]);

        if ($keys === null) {
            throw (new ModelNotFoundException)->setModel(SavedSearch::class, [$id]);
        }

        $id = $keys[0];

        return $user->getConnection()->transaction(function () use ($user, $id): bool {
            $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            return SavedSearch::query()->whereMorphedTo('user', $user)->whereKey($id)->lockForUpdate()->firstOrFail()->delete() === true;
        });
    }
}
