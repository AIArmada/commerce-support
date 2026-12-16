<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Targeting\Evaluators;

use AIArmada\CommerceSupport\Targeting\Contracts\TargetingContextInterface;
use AIArmada\CommerceSupport\Targeting\Contracts\TargetingRuleEvaluator;
use AIArmada\CommerceSupport\Targeting\Enums\TargetingRuleType;
use AIArmada\CommerceSupport\Targeting\Exceptions\TargetingRuleEvaluationException;
use Carbon\CarbonInterface;
use DateTimeZone;
use Throwable;

/**
 * Evaluates day of week targeting rules.
 */
class DayOfWeekEvaluator implements TargetingRuleEvaluator
{
    private const DAY_MAP = [
        'sun' => CarbonInterface::SUNDAY,
        'sunday' => CarbonInterface::SUNDAY,
        'mon' => CarbonInterface::MONDAY,
        'monday' => CarbonInterface::MONDAY,
        'tue' => CarbonInterface::TUESDAY,
        'tuesday' => CarbonInterface::TUESDAY,
        'wed' => CarbonInterface::WEDNESDAY,
        'wednesday' => CarbonInterface::WEDNESDAY,
        'thu' => CarbonInterface::THURSDAY,
        'thursday' => CarbonInterface::THURSDAY,
        'fri' => CarbonInterface::FRIDAY,
        'friday' => CarbonInterface::FRIDAY,
        'sat' => CarbonInterface::SATURDAY,
        'saturday' => CarbonInterface::SATURDAY,
    ];

    public function supports(string $type): bool
    {
        return $type === TargetingRuleType::DayOfWeek->value;
    }

    public function evaluate(array $rule, TargetingContextInterface $context): bool
    {
        $days = (array) ($rule['values'] ?? $rule['days'] ?? []);
        $operator = $rule['operator'] ?? 'in';

        if ($this->validate($rule) !== []) {
            throw TargetingRuleEvaluationException::forRule($this->getType(), 'invalid days or timezone');
        }

        try {
            $timezone = $rule['timezone'] ?? $context->getTimezone();
            $now = $context->getCurrentTime($timezone);
        } catch (Throwable $exception) {
            throw TargetingRuleEvaluationException::forRule($this->getType(), 'invalid timezone', $exception);
        }

        $currentDay = $now->dayOfWeek;

        $normalizedDays = $this->normalizeDays($days);

        return match ($operator) {
            'in' => in_array($currentDay, $normalizedDays, true),
            'not_in' => ! in_array($currentDay, $normalizedDays, true),
            default => throw TargetingRuleEvaluationException::forRule($this->getType(), 'invalid operator'),
        };
    }

    public function getType(): string
    {
        return TargetingRuleType::DayOfWeek->value;
    }

    public function validate(array $rule): array
    {
        $errors = [];

        $days = $rule['values'] ?? $rule['days'] ?? null;
        if (array_key_exists('days', $rule) && array_key_exists('values', $rule)) {
            $errors[] = 'Conflicting day operands';
        }

        if (! is_array($days) || ! array_is_list($days) || $days === []) {
            $errors[] = 'A non-empty day list is required';
        } else {
            foreach ($days as $day) {
                if ($this->normalizeDay($day) === null) {
                    $errors[] = 'Invalid day of week';
                }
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

        return $errors;
    }

    /**
     * @param  array<mixed>  $days
     * @return array<int>
     */
    private function normalizeDays(array $days): array
    {
        $normalized = [];

        foreach ($days as $day) {
            $lookup = $this->normalizeDay($day);

            if ($lookup !== null) {
                $normalized[] = $lookup;
            }
        }

        return array_values(array_unique($normalized));
    }

    private function normalizeDay(mixed $day): ?int
    {
        if (is_int($day) || (is_string($day) && preg_match('/^[0-6]$/D', $day))) {
            $number = (int) $day;

            return $number >= 0 && $number <= 6 ? $number : null;
        }

        return is_string($day) ? (self::DAY_MAP[mb_strtolower($day)] ?? null) : null;
    }
}
