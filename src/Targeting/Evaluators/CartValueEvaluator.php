<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Targeting\Evaluators;

use AIArmada\CommerceSupport\Targeting\Contracts\TargetingContextInterface;
use AIArmada\CommerceSupport\Targeting\Contracts\TargetingRuleEvaluator;
use AIArmada\CommerceSupport\Targeting\Enums\TargetingRuleType;
use AIArmada\CommerceSupport\Targeting\RuleOperandValidation;

/**
 * Evaluates cart value targeting rules.
 */
class CartValueEvaluator implements TargetingRuleEvaluator
{
    public function supports(string $type): bool
    {
        return $type === TargetingRuleType::CartValue->value;
    }

    public function evaluate(array $rule, TargetingContextInterface $context): bool
    {
        if ($this->validate($rule) !== []) {
            return false;
        }

        $cartValue = $context->getCartValue();
        $operator = $rule['operator'] ?? '>=';

        return match ($operator) {
            '=' => $cartValue === (int) ($rule['value'] ?? 0),
            '!=' => $cartValue !== (int) ($rule['value'] ?? 0),
            '>' => $cartValue > (int) ($rule['value'] ?? 0),
            '>=' => $cartValue >= (int) ($rule['value'] ?? 0),
            '<' => $cartValue < (int) ($rule['value'] ?? 0),
            '<=' => $cartValue <= (int) ($rule['value'] ?? 0),
            'between' => $cartValue >= (int) ($rule['min'] ?? 0) && $cartValue <= (int) ($rule['max'] ?? PHP_INT_MAX),
            default => false,
        };
    }

    public function getType(): string
    {
        return TargetingRuleType::CartValue->value;
    }

    public function validate(array $rule): array
    {
        return RuleOperandValidation::errors(TargetingRuleType::CartValue, $rule);
    }
}
