<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Targeting\Evaluators;

use AIArmada\CommerceSupport\Targeting\Contracts\TargetingContextInterface;
use AIArmada\CommerceSupport\Targeting\Contracts\TargetingRuleEvaluator;
use AIArmada\CommerceSupport\Targeting\Enums\TargetingRuleType;
use AIArmada\CommerceSupport\Targeting\Exceptions\TargetingRuleEvaluationException;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Throwable;

/**
 * Evaluates date range targeting rules.
 */
class DateRangeEvaluator implements TargetingRuleEvaluator
{
    public function supports(string $type): bool
    {
        return $type === TargetingRuleType::DateRange->value;
    }

    public function evaluate(array $rule, TargetingContextInterface $context): bool
    {
        $operator = $rule['operator'] ?? 'between';

        try {
            $timezone = $rule['timezone'] ?? $context->getTimezone();
            $now = $context->getCurrentTime($timezone);

            return match ($operator) {
                'between' => $this->evaluateBetween($rule, $now),
                'before' => $this->evaluateBefore($rule, $now),
                'after' => $this->evaluateAfter($rule, $now),
                default => throw TargetingRuleEvaluationException::forRule($this->getType(), 'invalid operator'),
            };
        } catch (TargetingRuleEvaluationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw TargetingRuleEvaluationException::forRule(
                TargetingRuleType::DateRange->value,
                'unexpected runtime error',
                $exception,
            );
        }
    }

    public function getType(): string
    {
        return TargetingRuleType::DateRange->value;
    }

    public function validate(array $rule): array
    {
        $errors = [];
        $operator = $rule['operator'] ?? 'between';
        $dates = match ($operator) {
            'between' => ['start' => $rule['start'] ?? $rule['start_date'] ?? null, 'end' => $rule['end'] ?? $rule['end_date'] ?? null],
            'before' => ['date' => $rule['date'] ?? $rule['end'] ?? $rule['end_date'] ?? null],
            'after' => ['date' => $rule['date'] ?? $rule['start'] ?? $rule['start_date'] ?? null],
            default => [],
        };

        foreach ($dates as $field => $date) {
            if (! $this->isValidDate($date)) {
                $errors[] = "Invalid or missing {$field} date";
            }
        }

        if (array_key_exists('timezone', $rule)) {
            try {
                if (! is_string($rule['timezone']) || $rule['timezone'] === '') {
                    $errors[] = 'Invalid timezone';
                } else {
                    new DateTimeZone($rule['timezone']);
                }
            } catch (Throwable) {
                $errors[] = 'Invalid timezone';
            }
        }

        if ($dates === []) {
            $errors[] = 'Invalid date range operator';
        }

        $aliases = match ($operator) {
            'before' => [['date', 'end', 'end_date']],
            'after' => [['date', 'start', 'start_date']],
            default => [['start', 'start_date'], ['end', 'end_date']],
        };

        foreach ($aliases as $keys) {
            if (count(array_intersect($keys, array_keys($rule))) > 1) {
                $errors[] = 'Conflicting date operands';
            }
        }

        if ($errors === [] && $operator === 'between') {
            try {
                $timezone = new DateTimeZone((string) ($rule['timezone'] ?? config('app.timezone', 'UTC')));
                $start = $this->parseDate($rule['start'] ?? $rule['start_date'] ?? null, 'start', $timezone);
                $end = $this->parseDate($rule['end'] ?? $rule['end_date'] ?? null, 'end', $timezone);

                if ($start->greaterThan($end)) {
                    $errors[] = 'Start date exceeds end date';
                }
            } catch (Throwable) {
                $errors[] = 'Invalid date range';
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function evaluateBetween(array $rule, CarbonImmutable $now): bool
    {
        $startDate = $this->parseDate($rule['start'] ?? $rule['start_date'] ?? null, 'start', $now->getTimezone());
        $endDate = $this->parseDate($rule['end'] ?? $rule['end_date'] ?? null, 'end', $now->getTimezone());

        if ($startDate->greaterThan($endDate)) {
            throw TargetingRuleEvaluationException::forRule($this->getType(), 'start date exceeds end date');
        }

        return $now->betweenIncluded($startDate, $endDate);
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function evaluateBefore(array $rule, CarbonImmutable $now): bool
    {
        $date = $this->parseDate($rule['date'] ?? $rule['end'] ?? $rule['end_date'] ?? null, 'date', $now->getTimezone());

        return $now->lessThan($date);
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function evaluateAfter(array $rule, CarbonImmutable $now): bool
    {
        $date = $this->parseDate($rule['date'] ?? $rule['start'] ?? $rule['start_date'] ?? null, 'date', $now->getTimezone());

        return $now->greaterThan($date);
    }

    private function isValidDate(mixed $date): bool
    {
        if (! is_string($date) || mb_trim($date) === '') {
            return false;
        }

        $parsed = date_parse($date);

        return $parsed['error_count'] === 0 && $parsed['warning_count'] === 0;
    }

    private function parseDate(mixed $date, string $field, DateTimeZone $timezone): CarbonImmutable
    {
        if (! is_string($date) || ! $this->isValidDate($date)) {
            throw TargetingRuleEvaluationException::forRule(
                TargetingRuleType::DateRange->value,
                sprintf('missing required date field "%s"', $field),
            );
        }

        try {
            return CarbonImmutable::parse($date, $timezone);
        } catch (Throwable $exception) {
            throw TargetingRuleEvaluationException::forRule(
                TargetingRuleType::DateRange->value,
                sprintf('invalid "%s" value "%s"', $field, $date),
                $exception,
            );
        }
    }
}
