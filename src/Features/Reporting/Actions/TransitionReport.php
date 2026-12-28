<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Reporting\Actions;

use AIArmada\CommerceSupport\Authorization\ReportPermission;
use AIArmada\CommerceSupport\Features\Reporting\Api\ReportStatus;
use AIArmada\CommerceSupport\Features\Reporting\Models\Report;
use AIArmada\CommerceSupport\Support\ModelLockKeys;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

final readonly class TransitionReport
{
    public function __construct(private Gate $gate) {}

    public function execute(string $id, ReportStatus $status, Model & Authenticatable $reviewer, ?string $resolution = null): bool
    {
        $model = app(Report::class);

        if (! $reviewer->exists || $reviewer->getConnection() !== $model->getConnection()) {
            throw new InvalidArgumentException('The reviewer must be persisted.');
        }

        $keys = ModelLockKeys::normalize($model, [$id]);

        if ($keys === null) {
            throw (new ModelNotFoundException)->setModel($model::class, [$id]);
        }

        $id = $keys[0];

        return $model->getConnection()->transaction(function () use ($model, $id, $status, $reviewer, $resolution): bool {
            $report = $model->newQuery()->whereKey($id)->lockForUpdate()->firstOrFail();
            $this->gate->forUser($reviewer)->authorize(ReportPermission::TransitionReport, $report);

            if ($report->status === $status) {
                return true;
            }

            $allowed = match ($report->status) {
                ReportStatus::Open => [ReportStatus::Triaged, ReportStatus::Resolved, ReportStatus::Dismissed],
                ReportStatus::Triaged => [ReportStatus::Open, ReportStatus::Resolved, ReportStatus::Dismissed],
                ReportStatus::Resolved, ReportStatus::Dismissed => [ReportStatus::Open],
            };

            if (! in_array($status, $allowed, true)) {
                throw new DomainException('Invalid report status transition.');
            }

            $now = CarbonImmutable::now();
            $report->status = $status;

            $report->last_state_change_at = $now;
            if ($status === ReportStatus::Open) {
                $report->reviewedBy()->dissociate();
            } else {
                $report->reviewedBy()->associate($reviewer);
            }

            if ($status === ReportStatus::Triaged) {
                $report->triaged_at = $now;
                $report->resolution = $resolution;
            } elseif ($status === ReportStatus::Resolved) {
                $report->resolved_at ??= $now;
                $report->resolution = $resolution;
            } elseif ($status === ReportStatus::Dismissed) {
                $report->dismissed_at ??= $now;
                $report->resolution = $resolution;
            } else {
                $report->triaged_at = null;
                $report->resolution = null;
            }

            return $report->save();
        });
    }
}
