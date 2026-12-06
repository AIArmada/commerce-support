<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\UserPreferences\Actions;

use AIArmada\CommerceSupport\Features\UserPreferences\Models\SavedSearch;
use AIArmada\CommerceSupport\Features\UserPreferences\Support\SavedSearchContent;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use RuntimeException;

final readonly class CreateSavedSearch
{
    public function __construct(private AssertSavedSearchQuota $quota) {}

    /** @param array<string, mixed> $content */
    public function execute(Model & Authenticatable $user, array $content, ?Model $searchable = null): SavedSearch
    {
        if (! $user->exists || $user->getConnection() !== (new SavedSearch)->getConnection() || ($searchable !== null && ! $searchable->exists)) {
            throw new InvalidArgumentException('Saved search identities must be persisted.');
        }

        return $user->getConnection()->transaction(function () use ($user, $content, $searchable): SavedSearch {
            $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $this->quota->execute($user);

            $search = new SavedSearch(SavedSearchContent::validate($content));
            $search->user()->associate($user);

            if ($searchable !== null) {
                $search->searchable()->associate($searchable);
            }

            if (! $search->saveOrFail()) {
                throw new RuntimeException('Saved search creation was cancelled.');
            }

            return $search;
        });
    }
}
