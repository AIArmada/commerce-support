<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Reporting\Actions;

use AIArmada\CommerceSupport\Features\Reporting\Models\Report;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

final readonly class ManageReportActorLifecycleAction
{
    /** @return array{reporter: list<string>, handler: list<string>} */
    public function snapshot(Model $actor): array
    {
        $this->validate($actor);

        return [
            'reporter' => array_values(app(Report::class)->newQuery()->whereMorphedTo('reporter', $actor)->orderBy('id')->pluck('id')->map(static fn (mixed $id): string => (string) $id)->all()),
            'handler' => array_values(app(Report::class)->newQuery()->whereMorphedTo('reviewedBy', $actor)->orderBy('id')->pluck('id')->map(static fn (mixed $id): string => (string) $id)->all()),
        ];
    }

    public function detach(Model $actor): void
    {
        $this->validate($actor);

        $actor->getConnection()->transaction(function () use ($actor): void {
            $actor->newQuery()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
            app(Report::class)->newQuery()->whereMorphedTo('reporter', $actor)->update(['reporter_type' => null, 'reporter_id' => null]);
            app(Report::class)->newQuery()->whereMorphedTo('reviewedBy', $actor)->update(['reviewed_by_type' => null, 'reviewed_by_id' => null]);
        });
    }

    /** @param array{reporter: list<string>, handler: list<string>} $snapshot */
    public function restore(Model $actor, array $snapshot): void
    {
        $this->validate($actor);

        foreach ([...$snapshot['reporter'], ...$snapshot['handler']] as $id) {
            if (! Str::isUuid($id)) {
                throw new InvalidArgumentException('Invalid report identifier.');
            }
        }

        $actor->getConnection()->transaction(function () use ($actor, $snapshot): void {
            $actor->newQuery()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();

            foreach (array_chunk(array_values(array_unique($snapshot['reporter'])), 500) as $batch) {
                app(Report::class)->newQuery()->whereKey($batch)->whereNull('reporter_type')->whereNull('reporter_id')
                    ->update(['reporter_type' => $actor->getMorphClass(), 'reporter_id' => $actor->getKey()]);
            }

            foreach (array_chunk(array_values(array_unique($snapshot['handler'])), 500) as $batch) {
                app(Report::class)->newQuery()->whereKey($batch)->whereNull('reviewed_by_type')->whereNull('reviewed_by_id')
                    ->update(['reviewed_by_type' => $actor->getMorphClass(), 'reviewed_by_id' => $actor->getKey()]);
            }
        });
    }

    private function validate(Model $actor): void
    {
        if (! $actor->exists || $actor->getConnection() !== app(Report::class)->getConnection() || ! $actor->newQuery()->whereKey($actor->getKey())->exists()) {
            throw new InvalidArgumentException('A persisted report actor on the report connection is required.');
        }
    }
}
