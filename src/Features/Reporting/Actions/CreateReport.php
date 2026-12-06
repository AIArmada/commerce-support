<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Reporting\Actions;

use AIArmada\CommerceSupport\Features\Reporting\Api\ReportSeverity;
use AIArmada\CommerceSupport\Features\Reporting\Models\Report;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use RuntimeException;

final readonly class CreateReport
{
    /** @param array<string,mixed> $content */
    public function execute(Model $reportable, (Model & Authenticatable) | null $reporter, array $content, ReportSeverity $severity = ReportSeverity::Medium, ?string $reporterFingerprint = null): Report
    {
        if (! $reportable->exists || ($reporter !== null && ! $reporter->exists)) {
            throw new InvalidArgumentException('Report identities must be persisted.');
        }

        $report = app(Report::class)->newInstance($content);

        if ($reportable->getConnection() !== $report->getConnection() || ($reporter !== null && $reporter->getConnection() !== $report->getConnection())) {
            throw new InvalidArgumentException('Report identities must share the report database connection.');
        }

        $report->severity = $severity;
        $report->reporter_fingerprint = $reporterFingerprint;
        $report->reportable()->associate($reportable);

        if ($reporter !== null) {
            $report->reporter()->associate($reporter);
        }

        if (! $report->saveOrFail()) {
            throw new RuntimeException('Report creation failed.');
        }

        return $report;
    }
}
