<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Reporting\Models;

use AIArmada\CommerceSupport\Features\Reporting\Api\ReportSeverity;
use AIArmada\CommerceSupport\Features\Reporting\Api\ReportStatus;
use Carbon\CarbonImmutable;
use Eloquent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $reportable_type
 * @property string $reportable_id
 * @property string|null $reporter_type
 * @property string|null $reporter_id
 * @property string|null $reporter_fingerprint
 * @property string $report_type
 * @property ReportStatus $status
 * @property ReportSeverity $severity
 * @property string|null $title
 * @property string|null $message
 * @property string|null $reviewed_by_type
 * @property string|null $reviewed_by_id
 * @property CarbonImmutable|null $reported_at
 * @property CarbonImmutable|null $triaged_at
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable|null $dismissed_at
 * @property CarbonImmutable|null $last_state_change_at
 * @property string|null $resolution
 * @property string|null $internal_notes
 * @property array<array-key, mixed>|null $metadata
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Model|Eloquent $reportable
 * @property-read Model|Eloquent|null $reporter
 * @property-read Model|Eloquent|null $reviewedBy
 */
class Report extends Model
{
    use HasFactory;
    use HasUuids;

    /**
     * Only reporter-supplied content is mass-assignable. Polymorphic
     * identities (reportable/reporter/reviewed_by), workflow state
     * (status/severity/resolution/internal_notes) and lifecycle timestamps
     * must be set server-side via relationships or explicit transitions.
     *
     * @var list<string>
     */
    protected $fillable = [
        'report_type',
        'title', 'message',
        'metadata',
    ];

    /**
     * @var array<string, string>
     */
    protected $attributes = [
        'status' => 'open',
        'severity' => 'medium',
    ];

    public function getTable(): string
    {
        return config('commerce-support.database.tables.reports', 'reports');
    }

    protected function casts(): array
    {
        return [
            'status' => ReportStatus::class,
            'severity' => ReportSeverity::class,
            'reported_at' => 'immutable_datetime',
            'triaged_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'dismissed_at' => 'immutable_datetime',
            'last_state_change_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    public function reportable(): MorphTo
    {
        return $this->morphTo();
    }

    public function reporter(): MorphTo
    {
        return $this->morphTo();
    }

    public function reviewedBy(): MorphTo
    {
        return $this->morphTo();
    }

    protected static function booted(): void
    {
        static::creating(function (Report $report): void {
            $report->reported_at ??= CarbonImmutable::now();
            $report->last_state_change_at ??= $report->reported_at;

            match ($report->status) {
                ReportStatus::Triaged => $report->triaged_at ??= $report->reported_at,
                ReportStatus::Resolved => $report->resolved_at ??= $report->reported_at,
                ReportStatus::Dismissed => $report->dismissed_at ??= $report->reported_at,
                ReportStatus::Open => null,
            };
        });
    }
}
