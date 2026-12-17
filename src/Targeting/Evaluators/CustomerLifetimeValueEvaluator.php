<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Targeting\Evaluators;

use AIArmada\CommerceSupport\Targeting\Contracts\TargetingContextInterface;
use AIArmada\CommerceSupport\Targeting\Contracts\TargetingRuleEvaluator;
use AIArmada\CommerceSupport\Targeting\Enums\TargetingRuleType;
use AIArmada\CommerceSupport\Targeting\RuleOperandValidation;

/**
 * Evaluates customer lifetime value targeting rules.
 */
class CustomerLifetimeValueEvaluator implements TargetingRuleEvaluator
{
    public function supports(string $type): bool
    {
        return $type === TargetingRuleType::CustomerLifetimeValue->value;
    }

    public function evaluate(array $rule, TargetingContextInterface $context): bool
    {
        if ($this->validate($rule) !== []) {
            return false;
        }

        $clv = $context->getCustomerLifetimeValue();
        $operator = $rule['operator'] ?? '>=';

        return match ($operator) {
            '=' => $clv === (int) ($rule['value'] ?? 0),
            '!=' => $clv !== (int) ($rule['value'] ?? 0),
            '>' => $clv > (int) ($rule['value'] ?? 0),
            '>=' => $clv >= (int) ($rule['value'] ?? 0),
            '<' => $clv < (int) ($rule['value'] ?? 0),
            '<=' => $clv <= (int) ($rule['value'] ?? 0),
            'between' => $clv >= (int) ($rule['min'] ?? 0) && $clv <= (int) ($rule['max'] ?? PHP_INT_MAX),
            default => false,
        };
    }

    public function getType(): string
    {
        return TargetingRuleType::CustomerLifetimeValue->value;
    }

    public function validate(array $rule): array
    {
        return RuleOperandValidation::errors(TargetingRuleType::CustomerLifetimeValue, $rule);
    }
}
