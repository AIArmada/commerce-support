<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Reporting\Actions;

use AIArmada\CommerceSupport\Features\Reporting\Models\Report;
use Illuminate\Support\Str;
use RuntimeException;

final readonly class DeleteReports
{
    /** @param list<string> $ids */
    public function execute(array $ids): int
    {
        $model = app(Report::class);
        $ids = array_values(array_unique(array_filter($ids, Str::isUuid(...))));

        return $model->getConnection()->transaction(function () use ($model, $ids): int {
            $deleted = 0;

            foreach (array_chunk($ids, 100) as $batch) {
                $reports = $model->newQuery()->whereKey($batch)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

                foreach ($batch as $id) {
                    $report = $reports->get($id);

                    if (! $report instanceof Report) {
                        continue;
                    }

                    if ($report->delete() !== true) {
                        throw new RuntimeException('Report deletion was rejected.');
                    }

                    $deleted++;
                }
            }

            return $deleted;
        });
    }
}
