<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\UserPreferences\Actions;

use AIArmada\CommerceSupport\Features\UserPreferences\Models\SavedSearch;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use RuntimeException;

final readonly class DeleteOwnerSavedSearchesAction
{
    public function execute(Model & Authenticatable $owner): void
    {
        if (! $owner->exists || $owner->getConnection() !== (new SavedSearch)->getConnection()) {
            throw new InvalidArgumentException('A persisted saved search owner on the search connection is required.');
        }

        $owner->getConnection()->transaction(function () use ($owner): void {
            $owner->newQuery()->whereKey($owner->getKey())->lockForUpdate()->firstOrFail();

            SavedSearch::query()->whereMorphedTo('user', $owner)->lockForUpdate()->eachById(static function (SavedSearch $search): void {
                if ($search->delete() !== true) {
                    throw new RuntimeException('Saved search deletion failed.');
                }
            });
        });
    }
}
