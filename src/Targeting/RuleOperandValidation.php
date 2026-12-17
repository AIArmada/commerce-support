<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Targeting;

use AIArmada\CommerceSupport\Support\MoneyNormalizer;
use AIArmada\CommerceSupport\Targeting\Enums\TargetingRuleType;
use Brick\Math\Exception\MathException;
use InvalidArgumentException;

final class RuleOperandValidation
{
    /**
     * @param  array<string, mixed>  $rule
     * @return list<string>
     */
    public static function errors(TargetingRuleType $type, array $rule): array
    {
        $operator = $rule['operator'] ?? null;
        $numeric = in_array($type, [TargetingRuleType::CartValue, TargetingRuleType::CartQuantity, TargetingRuleType::CustomerLifetimeValue, TargetingRuleType::ProductQuantity, TargetingRuleType::ItemConstraint], true);

        if ($numeric) {
            if (array_key_exists('operator', $rule) && (! is_string($operator) || ! isset($type->getOperators()[$operator]))) {
                return ['Invalid numeric operator'];
            }

            if (array_key_exists('values', $rule) || ($operator === 'between' ? array_key_exists('value', $rule) : (array_key_exists('min', $rule) || array_key_exists('max', $rule)))) {
                return ['Conflicting numeric operands'];
            }

            try {
                if ($operator === 'between') {
                    $min = MoneyNormalizer::checkedMinor($rule['min'] ?? null);
                    $max = MoneyNormalizer::checkedMinor($rule['max'] ?? null);

                    if ($min > $max) {
                        return ['Minimum exceeds maximum'];
                    }
                } else {
                    MoneyNormalizer::checkedMinor($rule['value'] ?? null);
                }
            } catch (InvalidArgumentException | MathException) {
                return ['Numeric operands must be representable integers'];
            }
        }

        if ($type === TargetingRuleType::FirstPurchase && array_key_exists('value', $rule) && ! is_bool($rule['value'])) {
            return ['First purchase requires a boolean'];
        }

        if ($type === TargetingRuleType::CouponUsageLimit) {
            try {
                if (MoneyNormalizer::checkedMinor($rule['max_uses'] ?? null) < 0) {
                    return ['Usage limit cannot be negative'];
                }
            } catch (InvalidArgumentException | MathException) {
                return ['Invalid usage limit'];
            }
        }

        if (in_array($type, [TargetingRuleType::ItemAttribute, TargetingRuleType::ItemConstraint], true) && array_key_exists('match', $rule) && ! in_array($rule['match'], ['any', 'all', 'none'], true)) {
            return ['Invalid item match mode'];
        }

        if ($type === TargetingRuleType::ItemConstraint && array_key_exists('constraint', $rule) && ! in_array($rule['constraint'], ['quantity', 'price', 'total'], true)) {
            return ['Invalid item constraint'];
        }

        foreach (['attribute', 'key'] as $key) {
            if (array_key_exists($key, $rule) && (! is_string($rule[$key]) || mb_trim($rule[$key]) === '')) {
                return ['Invalid attribute or metadata key'];
            }
        }

        if (in_array($type, [TargetingRuleType::UserAttribute, TargetingRuleType::ItemAttribute], true) && in_array($operator, ['contains', 'starts_with', 'ends_with'], true) && ! is_string($rule['value'] ?? null)) {
            return ['String operand required'];
        }

        if (in_array($type, [TargetingRuleType::UserAttribute, TargetingRuleType::ItemAttribute, TargetingRuleType::Metadata], true)) {
            $comparison = $operator ?? '=';

            if (in_array($comparison, ['=', '!=', 'contains', 'starts_with', 'ends_with'], true) && ! array_key_exists('value', $rule)) {
                return ['Comparison operand is required'];
            }

            if ($comparison === 'in' && (! is_array($rule['values'] ?? null) || ! array_is_list($rule['values']) || $rule['values'] === [])) {
                return ['Comparison requires a non-empty values list'];
            }

            if (($comparison === 'in' && array_key_exists('value', $rule)) || ($comparison !== 'in' && array_key_exists('values', $rule))) {
                return ['Conflicting comparison operands'];
            }
        }

        if ($type === TargetingRuleType::ProductQuantity) {
            if (array_key_exists('product', $rule) === array_key_exists('products', $rule)
                || (array_key_exists('product', $rule) && ! self::identifier($rule['product']))
                || (array_key_exists('products', $rule) && (! is_array($rule['products']) || ! array_is_list($rule['products']) || $rule['products'] === []))) {
                return ['Exactly one product identifier or non-empty product list is required'];
            }
        }

        if (in_array($type, [TargetingRuleType::UserSegment, TargetingRuleType::CategoryInCart, TargetingRuleType::ProductInCart, TargetingRuleType::Geographic], true)) {
            $alternative = $type === TargetingRuleType::Geographic ? 'countries' : 'value';

            if (array_key_exists('values', $rule) && array_key_exists($alternative, $rule)) {
                return ['Conflicting identifier operands'];
            }
        }

        if (in_array($type, [TargetingRuleType::Channel, TargetingRuleType::Device, TargetingRuleType::Currency, TargetingRuleType::Referrer], true)) {
            $list = in_array($operator, ['in', 'not_in'], true);

            if ($list) {
                if (array_key_exists('value', $rule) || ! is_array($rule['values'] ?? null) || ! array_is_list($rule['values'])) {
                    return ['Expected a string identifier list'];
                }
            } elseif (array_key_exists('values', $rule) || ! self::identifier($rule['value'] ?? null, true)) {
                return ['Expected a string identifier'];
            }
        }

        if ($type === TargetingRuleType::CouponUsageLimit && array_key_exists('code', $rule) && ! self::identifier($rule['code'], true)) {
            return ['Invalid coupon code'];
        }

        $identifiers = match ($type) {
            TargetingRuleType::UserSegment, TargetingRuleType::CategoryInCart, TargetingRuleType::ProductInCart => [$rule['values'] ?? $rule['value'] ?? null],
            TargetingRuleType::ProductQuantity => [$rule['products'] ?? $rule['product'] ?? null],
            TargetingRuleType::Geographic => [$rule['values'] ?? $rule['countries'] ?? null],
            TargetingRuleType::Channel, TargetingRuleType::Device, TargetingRuleType::Currency, TargetingRuleType::Referrer => [in_array($operator, ['in', 'not_in'], true) ? ($rule['values'] ?? null) : ($rule['value'] ?? null)],
            TargetingRuleType::PaymentMethod => array_intersect_key($rule, array_flip(['methods', 'exclude'])),
            TargetingRuleType::ReferralSource => array_intersect_key($rule, array_flip(['utm_source', 'utm_medium', 'utm_campaign', 'referrer_domain', 'sources', 'exclude_sources'])),
            default => [],
        };

        foreach ($identifiers as $identifier) {
            $values = is_array($identifier) ? $identifier : [$identifier];

            if ($values === [] || ! array_is_list($values)) {
                return ['Identifier list cannot be empty'];
            }

            foreach ($values as $value) {
                $stringOnly = ! in_array($type, [TargetingRuleType::ProductQuantity, TargetingRuleType::ProductInCart, TargetingRuleType::CategoryInCart, TargetingRuleType::UserSegment], true);

                if (! self::identifier($value, $stringOnly)) {
                    return ['Invalid targeting identifier'];
                }
            }
        }

        foreach (['values', 'countries', 'products', 'methods', 'exclude', 'sources', 'exclude_sources'] as $key) {
            if (! array_key_exists($key, $rule) || ! is_array($rule[$key])) {
                continue;
            }

            if ($rule[$key] === []) {
                return ['Operand list cannot be empty'];
            }

            foreach ($rule[$key] as $value) {
                if (! is_scalar($value) || (is_string($value) && mb_trim($value) === '')) {
                    return ['Invalid operand list member'];
                }
            }
        }

        return [];
    }

    private static function identifier(mixed $value, bool $stringOnly = false): bool
    {
        return (is_string($value) || (! $stringOnly && is_int($value))) && mb_trim((string) $value) !== '';
    }
}
