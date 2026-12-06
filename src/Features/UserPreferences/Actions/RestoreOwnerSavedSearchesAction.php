<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\UserPreferences\Actions;

use AIArmada\CommerceSupport\Data\RecordReference;
use AIArmada\CommerceSupport\Features\UserPreferences\Models\SavedSearch;
use AIArmada\CommerceSupport\Features\UserPreferences\Support\SavedSearchContent;
use AIArmada\CommerceSupport\Support\EloquentRecordReference;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final readonly class RestoreOwnerSavedSearchesAction
{
    public function __construct(private AssertSavedSearchQuota $quota) {}

    /** @param list<array<string, mixed>> $records */
    public function execute(Model & Authenticatable $owner, array $records): void
    {
        if (! $owner->exists || $owner->getConnection() !== (new SavedSearch)->getConnection()) {
            throw new InvalidArgumentException('A persisted saved search owner on the search connection is required.');
        }

        $selected = [];

        foreach ($records as $row) {
            if (($row['user_type'] ?? null) !== $owner->getMorphClass()
                || ($row['user_id'] ?? null) !== (string) $owner->getKey()
                || ! is_string($row['id'] ?? null)
                || ! Str::isUuid($row['id'])) {
                throw new InvalidArgumentException('Invalid saved search snapshot.');
            }

            $selected[$row['id']] ??= $row;
        }

        $owner->getConnection()->transaction(function () use ($owner, $selected): void {
            $owner->newQuery()->whereKey($owner->getKey())->lockForUpdate()->firstOrFail();

            $existing = SavedSearch::query()->whereKey(array_keys($selected))->lockForUpdate()->get()->keyBy('id');
            foreach ($existing as $search) {
                if ($search->user_type !== $owner->getMorphClass() || $search->user_id !== (string) $owner->getKey()) {
                    throw new InvalidArgumentException('Saved search identity belongs to another owner.');
                }
            }

            $pending = array_diff_key($selected, $existing->all());
            $this->quota->execute($owner, count($pending));

            foreach ($pending as $row) {
                $search = new SavedSearch(SavedSearchContent::validate($row));
                $search->id = $row['id'];
                $search->user()->associate($owner);

                $type = $row['searchable_type'] ?? null;
                $id = $row['searchable_id'] ?? null;

                if ($type !== null || $id !== null) {
                    if (! is_string($type) || ! is_string($id)) {
                        throw new InvalidArgumentException('Invalid saved search target.');
                    }

                    $target = EloquentRecordReference::resolve(new RecordReference($type, $id));

                    if ($target === null || $target->getMorphClass() !== $type) {
                        throw new InvalidArgumentException('Invalid saved search target.');
                    }

                    $search->searchable()->associate($target);
                }

                $search->timestamps = false;
                $search->created_at = $row['created_at'] ?? $search->freshTimestamp();
                $search->updated_at = $row['updated_at'] ?? $search->created_at;

                if (! $search->saveQuietly()) {
                    throw new RuntimeException('Saved search restoration failed.');
                }
            }
        });
    }
}
