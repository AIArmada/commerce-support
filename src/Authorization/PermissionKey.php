<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Authorization;

use Illuminate\Support\Str;
use InvalidArgumentException;

final class PermissionKey
{
    public const string SEPARATOR = '.';

    public static function for(string $subject, string $action): string
    {
        return self::normalizeSubject($subject) . self::SEPARATOR . self::normalizeAction($action);
    }

    public static function forModel(string $modelClass, string $action): string
    {
        return self::for(class_basename($modelClass), $action);
    }

    public static function normalizeSubject(string $subject): string
    {
        $trimmed = mb_trim($subject);

        if ($trimmed === '') {
            throw new InvalidArgumentException('Permission subject must not be empty.');
        }

        $segments = explode(self::SEPARATOR, $trimmed);
        $normalized = [];

        foreach ($segments as $segment) {
            $segment = mb_trim($segment);

            if ($segment === '') {
                throw new InvalidArgumentException('Permission subject segments must not be empty.');
            }

            if ($segment === '*') {
                $normalized[] = '*';

                continue;
            }

            $kebab = Str::kebab(Str::camel(str_replace(['_', ' '], '-', $segment)));

            if ($kebab === '') {
                throw new InvalidArgumentException('Permission subject segments must not be empty.');
            }

            $normalized[] = $kebab;
        }

        return implode(self::SEPARATOR, $normalized);
    }

    public static function normalizeAction(string $action): string
    {
        $trimmed = mb_trim($action);

        if ($trimmed === '') {
            throw new InvalidArgumentException('Permission action must not be empty.');
        }

        $segments = explode(self::SEPARATOR, $trimmed);
        $normalized = [];

        foreach ($segments as $segment) {
            $segment = mb_trim($segment);

            if ($segment === '') {
                throw new InvalidArgumentException('Permission action segments must not be empty.');
            }

            if ($segment === '*') {
                $normalized[] = '*';

                continue;
            }

            $camel = Str::camel($segment);

            if ($camel === '') {
                throw new InvalidArgumentException('Permission action segments must not be empty.');
            }

            $normalized[] = $camel;
        }

        return implode(self::SEPARATOR, $normalized);
    }

    public static function isValid(string $permission): bool
    {
        if ($permission === '' || str_contains($permission, '_') || mb_trim($permission) !== $permission) {
            return false;
        }

        $segments = explode(self::SEPARATOR, $permission);

        if (count($segments) < 2) {
            return false;
        }

        $subject = array_shift($segments);

        if (! self::isValidSubjectSegment($subject)) {
            return false;
        }

        foreach ($segments as $segment) {
            if (! self::isValidActionSegment($segment)) {
                return false;
            }
        }

        return true;
    }

    private static function isValidSubjectSegment(string $segment): bool
    {
        return $segment === '*' || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $segment) === 1;
    }

    private static function isValidActionSegment(string $segment): bool
    {
        return $segment === '*' || preg_match('/^[a-z][a-zA-Z0-9]*$/', $segment) === 1;
    }
}
