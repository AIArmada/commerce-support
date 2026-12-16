<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\IntegerOverflowException;
use Brick\Math\Exception\NumberFormatException;
use Brick\Math\RoundingMode;

final class CurrencyMinorMath
{
    public static function convert(int $amountMinor, string $from, string $to, string $rate): ?int
    {
        if (mb_strlen($rate) > 128 || ! preg_match('/^\\d+(?:\\.\\d+)?(?:[eE][+-]?\\d{1,3})?$/D', $rate)) {
            return null;
        }

        try {
            $decimal = BigDecimal::of($rate);

            if (! $decimal->isPositive()) {
                return null;
            }

            $amount = BigDecimal::ofUnscaledValue($amountMinor, MoneyFormatter::precisionFor($from));

            return $amount->multipliedBy($decimal)
                ->toScale(MoneyFormatter::precisionFor($to), RoundingMode::HalfUp)
                ->getUnscaledValue()
                ->toInt();
        } catch (IntegerOverflowException | NumberFormatException) {
            return null;
        }
    }
}
