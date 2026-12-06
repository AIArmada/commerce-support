<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\UserPreferences\Actions;

use AIArmada\CommerceSupport\Features\UserPreferences\Models\SavedSearch;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

final readonly class DeleteSavedSearch
{
    public function execute(Model & Authenticatable $user, string $id): bool
    {
        if (! $user->exists || $user->getConnection() !== (new SavedSearch)->getConnection()) {
            throw new InvalidArgumentException('User must be persisted.');
        }

        return $user->getConnection()->transaction(function () use ($user, $id): bool {
            $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            return SavedSearch::query()->whereMorphedTo('user', $user)->whereKey($id)->lockForUpdate()->firstOrFail()->delete() === true;
        });
    }
}
