<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Reporting\Actions;

use AIArmada\CommerceSupport\Authorization\ReportPermission;
use AIArmada\CommerceSupport\Features\Reporting\Models\Report;
use AIArmada\CommerceSupport\Support\ModelLockKeys;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;
use RuntimeException;

final readonly class UpdateReport
{
    public function __construct(private Gate $gate) {}

    /** @param array<string, mixed> $content */
    public function execute(string $id, Model & Authenticatable $actor, Model $reportable, (Model & Authenticatable) | null $reporter, array $content, ?string $resolution = null, (Model & Authenticatable) | null $reviewer = null): Report
    {
        $model = app(Report::class);

        foreach ([$actor, $reportable, $reporter, $reviewer] as $identity) {
            if ($identity instanceof Model && (! $identity->exists || $identity->getConnection() !== $model->getConnection())) {
                throw new InvalidArgumentException('Report identities must be persisted on the report database connection.');
            }
        }

        $keys = ModelLockKeys::normalize($model, [$id]);

        if ($keys === null) {
            throw (new ModelNotFoundException)->setModel($model::class, [$id]);
        }

        $id = $keys[0];

        return $model->getConnection()->transaction(function () use ($model, $id, $actor, $reportable, $reporter, $content, $resolution, $reviewer): Report {
            $report = $model->newQuery()->whereKey($id)->lockForUpdate()->firstOrFail();
            $this->gate->forUser($actor)->authorize(ReportPermission::UpdateReport, $report);
            $report->fill($content);
            $report->reportable()->associate($reportable);

            if ($reporter instanceof Model) {
                $report->reporter()->associate($reporter);
            } else {
                $report->reporter()->dissociate();
            }

            if ($reviewer instanceof Model) {
                $report->reviewedBy()->associate($reviewer);
            } else {
                $report->reviewedBy()->dissociate();
            }

            $report->resolution = $resolution;

            if (! $report->save()) {
                throw new RuntimeException('Report update was rejected.');
            }

            return $report;
        });
    }
}
