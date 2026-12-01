<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use AIArmada\CommerceSupport\Data\OwnerScopeConfig;
use AIArmada\CommerceSupport\Data\RecordReference;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

final class OwnerScopeConfigFactory
{
    /**
     * @param  class-string<Model>  $modelClass
     */
    public static function forModelClass(string $modelClass): OwnerScopeConfig
    {
        if (method_exists($modelClass, 'ownerScopeConfig')) {
            /** @var OwnerScopeConfig $config */
            $config = $modelClass::ownerScopeConfig();

            return $config;
        }

        return self::fromGlobal();
    }

    public static function fromGlobal(): OwnerScopeConfig
    {
        return self::fromConfig();
    }

    public static function fromConfig(
        ?string $configKey = null,
        ?bool $enabled = null,
        ?bool $includeGlobal = null,
        ?RecordReference $owner = null,
        ?string $ownerTypeColumn = null,
        ?string $ownerIdColumn = null,
        ?bool $autoAssignOnCreate = null,
    ): OwnerScopeConfig {
        return new OwnerScopeConfig(
            enabled: self::boolean(self::resolve($configKey, 'enabled', $enabled, OwnerScopeConfig::DEFAULT_ENABLED)),
            includeGlobal: self::boolean(self::resolve($configKey, 'include_global', $includeGlobal, OwnerScopeConfig::DEFAULT_INCLUDE_GLOBAL)),
            owner: $owner,
            ownerTypeColumn: self::column(self::resolve($configKey, 'owner_type_column', $ownerTypeColumn, OwnerScopeConfig::DEFAULT_OWNER_TYPE_COLUMN)),
            ownerIdColumn: self::column(self::resolve($configKey, 'owner_id_column', $ownerIdColumn, OwnerScopeConfig::DEFAULT_OWNER_ID_COLUMN)),
            autoAssignOnCreate: self::boolean(self::resolve($configKey, 'auto_assign_on_create', $autoAssignOnCreate, OwnerScopeConfig::DEFAULT_AUTO_ASSIGN_ON_CREATE)),
        );
    }

    private static function resolve(?string $configKey, string $setting, mixed $explicit, bool | string $default): mixed
    {
        if ($explicit !== null) {
            return $explicit;
        }

        if ($configKey !== null && $configKey !== '') {
            $package = self::configuredValue(config($configKey . '.' . $setting));

            if ($package !== null) {
                return $package;
            }
        }

        return self::configuredValue(config('commerce-support.owner.' . $setting)) ?? $default;
    }

    private static function configuredValue(mixed $value): mixed
    {
        return is_string($value) && mb_trim($value) === '' ? null : $value;
    }

    private static function boolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value) || is_int($value)) {
            return match (mb_strtolower(mb_trim((string) $value))) {
                'true', '1' => true,
                'false', '0' => false,
                default => throw new InvalidArgumentException('Invalid owner scope boolean configuration.'),
            };
        }

        throw new InvalidArgumentException('Invalid owner scope boolean configuration.');
    }

    private static function column(mixed $value): string
    {
        $column = is_string($value) ? mb_trim($value) : '';

        if ($column === '') {
            throw new InvalidArgumentException('Invalid owner scope column configuration.');
        }

        return $column;
    }
}
