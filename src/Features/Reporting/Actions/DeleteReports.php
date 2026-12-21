<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Reporting\Actions;

use AIArmada\CommerceSupport\Authorization\ReportPermission;
use AIArmada\CommerceSupport\Features\Reporting\Models\Report;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final readonly class DeleteReports
{
    public function __construct(private Gate $gate) {}

    /** @param list<string> $ids */
    public function execute(array $ids, Model & Authenticatable $actor): int
    {
        $model = app(Report::class);
        if (! $actor->exists || $actor->getConnection() !== $model->getConnection()) {
            throw new InvalidArgumentException('The report deletion actor must be persisted on the report database connection.');
        }

        $ids = array_values(array_unique(array_map(Str::lower(...), array_filter($ids, Str::isUuid(...)))));

        if ($ids === []) {
            return 0;
        }

        sort($ids, SORT_STRING);

        return $model->getConnection()->transaction(function () use ($model, $ids, $actor): int {
            $authorizedIds = [];
            $singleBatch = count($ids) <= 100;
            $gate = $this->gate->forUser($actor);

            foreach (array_chunk($ids, 100) as $batch) {
                $reports = $model->newQuery()->whereKey($batch)->orderBy('id')->lockForUpdate()->get();

                foreach ($reports as $report) {
                    $gate->authorize(ReportPermission::DeleteReport, $report);
                    $authorizedIds[] = (string) $report->getKey();
                }

                if ($singleBatch) {
                    return $this->deleteLockedReports($reports);
                }
            }

            $deleted = 0;

            foreach (array_chunk($authorizedIds, 100) as $batch) {
                $reports = $model->newQuery()->whereKey($batch)->orderBy('id')->lockForUpdate()->get();
                $deleted += $this->deleteLockedReports($reports);
            }

            return $deleted;
        });
    }

    /** @param Collection<int, Report> $reports */
    private function deleteLockedReports(Collection $reports): int
    {
        $deleted = 0;

        foreach ($reports as $report) {
            if ($report->delete() !== true) {
                throw new RuntimeException('Report deletion was rejected.');
            }

            $deleted++;
        }

        return $deleted;
    }
}
