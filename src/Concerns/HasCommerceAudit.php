<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Concerns;

use AIArmada\CommerceSupport\Support\PayloadDiff;
use AIArmada\CommerceSupport\Support\SensitiveAttributes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Events\AuditCustom;
use OwenIt\Auditing\Models\Audit;

/**
 * Shared trait for compliance-grade auditing across commerce packages.
 *
 * This trait provides a standardized way to audit model changes using
 * owen-it/laravel-auditing with PII protection and comprehensive tracking.
 *
 * Key differences from activity logging:
 * - Separate old/new value columns for compliance queries
 * - Built-in IP/User-Agent tracking
 * - State restoration capability with transitionTo()
 * - PII redaction support
 *
 * @example
 * ```php
 * use AIArmada\CommerceSupport\Concerns\HasCommerceAudit;
 * use OwenIt\Auditing\Contracts\Auditable;
 *
 * class Order extends Model implements Auditable
 * {
 *     use HasCommerceAudit;
 *
 *     protected $auditInclude = ['status', 'total', 'customer_id'];
 * }
 * ```
 */
trait HasCommerceAudit
{
    use Auditable;

    /**
     * Attributes to include in audit (if empty, all except $auditExclude).
     *
     * @var array<int, string>
     */
    protected $auditInclude = [];

    /**
     * Attributes to exclude from audit.
     *
     * @var array<int, string>
     */
    protected $auditExclude = [];

    /**
     * Maximum number of audit records to keep per model.
     */
    protected int $auditThreshold = 100;

    /**
     * Transform audit data before storage.
     *
     * This method allows redaction of PII or sensitive data.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function transformAudit(array $data): array
    {
        foreach (['old_values', 'new_values'] as $column) {
            if (! isset($data[$column]) || ! is_array($data[$column])) {
                continue;
            }

            foreach (array_keys($data[$column]) as $attribute) {
                $attribute = (string) $attribute;

                if ($this->isSensitiveAuditAttribute($attribute) && isset($data[$column][$attribute])) {
                    $data[$column][$attribute] = '[REDACTED]';
                }
            }
        }

        $existingTags = $data['tags'] ?? null;

        $tags = [];
        if (is_string($existingTags) && $existingTags !== '') {
            $tags = array_filter(array_map('trim', explode(',', $existingTags)));
        }

        $tags = array_merge($tags, $this->getAuditTags());

        $tags = array_values(array_unique(array_filter($tags)));
        $data['tags'] = $tags === [] ? null : implode(',', $tags);

        return $data;
    }

    /**
     * Record a custom audit event with explicit old/new values.
     *
     * Model-level and relation-level changes that Eloquent events never see
     * (related-state edits from admin pages, sync operations) audit through
     * here. Empty value sets record nothing.
     *
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function recordCustomAudit(string $event, array $oldValues, array $newValues): void
    {
        if ($oldValues === [] && $newValues === []) {
            return;
        }

        $previousAuditEvent = $this->auditEvent;
        $previousAuditCustomOld = is_array($this->auditCustomOld ?? null) ? $this->auditCustomOld : [];
        $previousAuditCustomNew = is_array($this->auditCustomNew ?? null) ? $this->auditCustomNew : [];
        $previousIsCustomEvent = $this->isCustomEvent;

        $this->auditEvent = $event;
        $this->auditCustomOld = $oldValues;
        $this->auditCustomNew = $newValues;
        $this->isCustomEvent = true;

        try {
            $this->preloadResolverData();

            event(new AuditCustom($this));
        } finally {
            $this->auditEvent = $previousAuditEvent;
            $this->auditCustomOld = $previousAuditCustomOld;
            $this->auditCustomNew = $previousAuditCustomNew;
            $this->isCustomEvent = $previousIsCustomEvent;
        }
    }

    /**
     * Diff two snapshots and record a custom audit for the differences.
     *
     * Comparison runs through {@see PayloadDiff}, so enum, date, and
     * identifier representations compare by meaning rather than PHP type.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function recordCustomAuditDifferences(string $event, array $before, array $after): void
    {
        $oldValues = [];
        $newValues = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $attribute) {
            $beforeHasValue = array_key_exists($attribute, $before);
            $afterHasValue = array_key_exists($attribute, $after);

            if ($beforeHasValue && $afterHasValue && PayloadDiff::equal(
                $before[$attribute],
                $after[$attribute],
                $attribute,
            )) {
                continue;
            }

            if ($beforeHasValue) {
                $oldValues[$attribute] = $before[$attribute];
            }

            if ($afterHasValue) {
                $newValues[$attribute] = $after[$attribute];
            }
        }

        $this->recordCustomAudit($event, $oldValues, $newValues);
    }

    /**
     * Get the attributes that should be audited.
     *
     * @return array<int, string>
     */
    public function getAuditInclude(): array
    {
        return $this->auditInclude;
    }

    /**
     * Get the attributes that should be excluded from audit.
     *
     * @return array<int, string>
     */
    public function getAuditExclude(): array
    {
        return array_merge($this->auditExclude, $this->getSensitiveFields());
    }

    /**
     * Get the maximum number of audit records to keep.
     */
    public function getAuditThreshold(): int
    {
        return $this->auditThreshold;
    }

    /**
     * Check if a specific attribute change should be audited.
     */
    public function isAuditableAttribute(string $attribute): bool
    {
        if (! empty($this->auditInclude)) {
            return in_array($attribute, $this->auditInclude, true);
        }

        return ! in_array($attribute, $this->getAuditExclude(), true);
    }

    /**
     * Restore the model to a previous audited state.
     *
     * @param  Audit  $audit
     * @param  bool  $old  Whether to restore to old values (true) or new values (false)
     */
    public function restoreToAuditState($audit, bool $old = true): bool
    {
        $key = $this->getKey();
        $auditKey = $audit->auditable_id;

        if (! $this->exists || $this->getMorphClass() !== $audit->auditable_type
            || $key === null || $auditKey === null || (string) $key === '' || (string) $key !== (string) $auditKey) {
            return false;
        }

        $values = $old ? $audit->old_values : $audit->new_values;

        if (empty($values)) {
            return false;
        }

        $restored = false;

        foreach ($values as $attribute => $value) {
            $attribute = (string) $attribute;

            if ($this->isFillable($attribute) && ! $this->isSensitiveAuditAttribute($attribute) && $value !== '[REDACTED]') {
                $this->setAttribute($attribute, $value);
                $restored = true;
            }
        }

        return $restored && $this->save();
    }

    /**
     * Get fields that should be redacted in audits.
     *
     * Override this to extend or replace the shared sensitive-attribute
     * list (credentials and PII) for the model.
     *
     * @return array<int, string>
     */
    protected function getSensitiveFields(): array
    {
        return SensitiveAttributes::list();
    }

    protected function isSensitiveAuditAttribute(string $attribute): bool
    {
        return SensitiveAttributes::matches($attribute)
            || in_array($attribute, $this->getAuditExclude(), true);
    }

    /**
     * Get tags for categorizing this audit.
     *
     * @return array<int, string>
     */
    protected function getAuditTags(): array
    {
        return ['commerce'];
    }
}
