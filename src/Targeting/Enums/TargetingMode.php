<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Targeting\Enums;

enum TargetingMode: string
{
    case All = 'all';
    case Any = 'any';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::All => 'All Rules Must Match',
            self::Any => 'Any Rule Must Match',
            self::Custom => 'Custom Expression',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::All => 'Valid only when ALL targeting rules are satisfied (AND logic)',
            self::Any => 'Valid when ANY targeting rule is satisfied (OR logic)',
            self::Custom => 'Use custom boolean expression with AND, OR, NOT operators',
        };
    }
}
