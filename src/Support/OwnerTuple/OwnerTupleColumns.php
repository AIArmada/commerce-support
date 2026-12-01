<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support\OwnerTuple;

use AIArmada\CommerceSupport\Data\OwnerScopeConfig;
use AIArmada\CommerceSupport\Support\OwnerScopeConfigFactory;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

final readonly class OwnerTupleColumns
{
    public function __construct(
        public string $ownerTypeColumn = OwnerScopeConfig::DEFAULT_OWNER_TYPE_COLUMN,
        public string $ownerIdColumn = OwnerScopeConfig::DEFAULT_OWNER_ID_COLUMN,
    ) {
        if ($this->ownerTypeColumn === '' || $this->ownerIdColumn === '') {
            throw new InvalidArgumentException('Owner tuple column names must not be empty.');
        }
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    public static function forModelClass(string $modelClass): self
    {
        return self::fromScopeConfig(OwnerScopeConfigFactory::forModelClass($modelClass));
    }

    public static function forConfigKey(string $configKey): self
    {
        return self::fromScopeConfig(OwnerScopeConfigFactory::fromConfig($configKey));
    }

    /**
     * @param  class-string<Model>|null  $modelClass
     */
    public static function forModelClassOrConfigKey(?string $modelClass = null, ?string $configKey = null): self
    {
        if ($modelClass !== null && method_exists($modelClass, 'ownerScopeConfig')) {
            return self::forModelClass($modelClass);
        }

        return self::fromScopeConfig(OwnerScopeConfigFactory::fromConfig($configKey));
    }

    private static function fromScopeConfig(OwnerScopeConfig $config): self
    {
        return new self(
            ownerTypeColumn: $config->ownerTypeColumn,
            ownerIdColumn: $config->ownerIdColumn,
        );
    }
}
