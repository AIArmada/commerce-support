<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Targeting\Evaluators;

use AIArmada\CommerceSupport\Targeting\Contracts\TargetingContextInterface;
use AIArmada\CommerceSupport\Targeting\Contracts\TargetingRuleEvaluator;
use AIArmada\CommerceSupport\Targeting\Enums\TargetingRuleType;
use AIArmada\CommerceSupport\Targeting\RuleOperandValidation;

/**
 * Evaluates cart quantity targeting rules.
 */
class CartQuantityEvaluator implements TargetingRuleEvaluator
{
    public function supports(string $type): bool
    {
        return $type === TargetingRuleType::CartQuantity->value;
    }

    public function evaluate(array $rule, TargetingContextInterface $context): bool
    {
        if ($this->validate($rule) !== []) {
            return false;
        }

        $quantity = $context->getCartQuantity();
        $operator = $rule['operator'] ?? '>=';

        return match ($operator) {
            '=' => $quantity === (int) ($rule['value'] ?? 0),
            '!=' => $quantity !== (int) ($rule['value'] ?? 0),
            '>' => $quantity > (int) ($rule['value'] ?? 0),
            '>=' => $quantity >= (int) ($rule['value'] ?? 0),
            '<' => $quantity < (int) ($rule['value'] ?? 0),
            '<=' => $quantity <= (int) ($rule['value'] ?? 0),
            'between' => $quantity >= (int) ($rule['min'] ?? 0) && $quantity <= (int) ($rule['max'] ?? PHP_INT_MAX),
            default => false,
        };
    }

    public function getType(): string
    {
        return TargetingRuleType::CartQuantity->value;
    }

    public function validate(array $rule): array
    {
        return RuleOperandValidation::errors(TargetingRuleType::CartQuantity, $rule);
    }
}
