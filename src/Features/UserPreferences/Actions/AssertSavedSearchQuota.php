<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\UserPreferences\Actions;

use AIArmada\CommerceSupport\Features\UserPreferences\Exceptions\SavedSearchQuotaExceeded;
use AIArmada\CommerceSupport\Features\UserPreferences\Models\SavedSearch;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

final readonly class AssertSavedSearchQuota
{
    public function execute(Model $owner, int $additional = 1): void
    {
        $limit = config('commerce-support.saved_searches.max_per_owner');

        if ($additional < 0 || ($limit !== null && (! is_int($limit) || $limit < 0))) {
            throw new InvalidArgumentException('Invalid saved search quota.');
        }

        if ($limit === null) {
            return;
        }

        if (SavedSearch::query()->whereMorphedTo('user', $owner)->count() + $additional > $limit) {
            throw new SavedSearchQuotaExceeded($limit);
        }
    }
}
