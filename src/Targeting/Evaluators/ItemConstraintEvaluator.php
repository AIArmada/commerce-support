<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Targeting\Evaluators;

use AIArmada\CommerceSupport\Support\MoneyNormalizer;
use AIArmada\CommerceSupport\Targeting\Contracts\TargetingContextInterface;
use AIArmada\CommerceSupport\Targeting\Contracts\TargetingRuleEvaluator;
use AIArmada\CommerceSupport\Targeting\Enums\TargetingRuleType;
use AIArmada\CommerceSupport\Targeting\Exceptions\TargetingRuleEvaluationException;
use AIArmada\CommerceSupport\Targeting\TargetingContext;
use Brick\Math\BigInteger;
use Brick\Math\Exception\MathException;
use InvalidArgumentException;

/**
 * Evaluates item constraint targeting rules (quantity, price, total).
 */
class ItemConstraintEvaluator implements TargetingRuleEvaluator
{
    public function supports(string $type): bool
    {
        return $type === TargetingRuleType::ItemConstraint->value;
    }

    public function evaluate(array $rule, TargetingContextInterface $context): bool
    {
        $constraint = $rule['constraint'] ?? 'quantity';
        $operator = $rule['operator'] ?? '>=';

        if (! $context instanceof TargetingContext) {
            return false;
        }

        $items = $context->getCartItems();
        if ($items->isEmpty()) {
            return false;
        }

        $matchingItems = $items->filter(function ($item) use ($constraint, $operator, $rule): bool {
            try {
                $value = match ($constraint) {
                    'quantity' => MoneyNormalizer::checkedMinor($item->quantity ?? 1),
                    'price' => MoneyNormalizer::checkedMinor($item->price ?? 0),
                    'total' => BigInteger::of(MoneyNormalizer::checkedMinor($item->price ?? 0))
                        ->multipliedBy(MoneyNormalizer::checkedMinor($item->quantity ?? 1))->toInt(),
                    default => throw new InvalidArgumentException('Unknown item constraint.'),
                };

                return $this->compare($value, $operator, $rule);
            } catch (InvalidArgumentException | MathException $exception) {
                throw TargetingRuleEvaluationException::forRule($this->getType(), 'Item amount is not representable.', $exception);
            }
        });

        $matchMode = $rule['match'] ?? 'any';

        return match ($matchMode) {
            'all' => $matchingItems->count() === $items->count(),
            'none' => $matchingItems->isEmpty(),
            default => $matchingItems->isNotEmpty(),
        };
    }

    public function getType(): string
    {
        return TargetingRuleType::ItemConstraint->value;
    }

    public function validate(array $rule): array
    {
        $errors = [];

        $operator = $rule['operator'] ?? '>=';

        if ($operator === 'between') {
            if (! isset($rule['min']) || ! is_numeric($rule['min'])) {
                $errors[] = 'Min value is required for between operator';
            }
            if (! isset($rule['max']) || ! is_numeric($rule['max'])) {
                $errors[] = 'Max value is required for between operator';
            }
        } else {
            if (! isset($rule['value']) || ! is_numeric($rule['value'])) {
                $errors[] = 'Value must be a number';
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function compare(int $value, string $operator, array $rule): bool
    {
        if ($operator === 'between') {
            return $value >= MoneyNormalizer::checkedMinor($rule['min'] ?? null)
                && $value <= MoneyNormalizer::checkedMinor($rule['max'] ?? null);
        }

        $target = MoneyNormalizer::checkedMinor($rule['value'] ?? null);

        return match ($operator) {
            '=' => $value === $target,
            '!=' => $value !== $target,
            '>' => $value > $target,
            '>=' => $value >= $target,
            '<' => $value < $target,
            '<=' => $value <= $target,
            default => false,
        };
    }
}
