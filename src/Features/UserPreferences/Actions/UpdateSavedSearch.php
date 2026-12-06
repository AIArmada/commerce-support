<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\UserPreferences\Actions;

use AIArmada\CommerceSupport\Features\UserPreferences\Models\SavedSearch;
use AIArmada\CommerceSupport\Features\UserPreferences\Support\SavedSearchContent;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use RuntimeException;

final readonly class UpdateSavedSearch
{
    /** @param array<string,mixed> $content */
    public function execute(Model & Authenticatable $user, string $id, array $content): SavedSearch
    {
        if (! $user->exists || $user->getConnection() !== (new SavedSearch)->getConnection()) {
            throw new InvalidArgumentException('User must be persisted.');
        }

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
