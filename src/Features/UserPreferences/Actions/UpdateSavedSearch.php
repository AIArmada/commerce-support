<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\UserPreferences\Actions;

use AIArmada\CommerceSupport\Features\UserPreferences\Models\SavedSearch;
use AIArmada\CommerceSupport\Features\UserPreferences\Support\SavedSearchContent;
use AIArmada\CommerceSupport\Support\ModelLockKeys;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use RuntimeException;

final readonly class UpdateSavedSearch
{
    /** @param array<string,mixed> $content */
    public function execute(Model & Authenticatable $user, string $id, array $content): SavedSearch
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

        return $user->getConnection()->transaction(function () use ($user, $id, $content): SavedSearch {
            $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $search = SavedSearch::query()->whereMorphedTo('user', $user)->whereKey($id)->lockForUpdate()->firstOrFail();

            $attributes = Arr::only($content, $search->getFillable());
            SavedSearchContent::validate(array_replace($search->only($search->getFillable()), $attributes));

            if ($attributes !== [] && ! $search->fill($attributes)->saveOrFail()) {
                throw new RuntimeException('Saved search update failed.');
            }

            return $search;
        });
    }
}
