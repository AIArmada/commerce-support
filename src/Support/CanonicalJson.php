<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

final class CanonicalJson
{
    public static function normalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $nested) {
            $value[$key] = self::normalize($nested);
        }

        return $value;
    }
}
