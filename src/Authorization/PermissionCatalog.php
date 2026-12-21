<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Authorization;

use AIArmada\CommerceSupport\Authorization\Contracts\DescribesPermission;
use BackedEnum;
use InvalidArgumentException;

final class PermissionCatalog
{
    /** @var array<class-string, list<string>> */
    private array $modelActions = [];

    /** @var array<string, array{permission: string, label: string, group: string}> */
    private array $capabilities = [];

    /**
     * @param  class-string  $modelClass
     * @param  list<string>  $actions
     */
    public function registerModelActions(string $modelClass, array $actions): void
    {
        $normalized = array_map(
            static fn (string $action): string => PermissionKey::normalizeAction($action),
            $actions,
        );

        $existing = $this->modelActions[$modelClass] ?? [];
        $this->modelActions[$modelClass] = array_values(array_unique([...$existing, ...$normalized]));
    }

    public function registerCapability(BackedEnum | string $permission, string $label, string $group): void
    {
        $value = $permission instanceof BackedEnum ? (string) $permission->value : $permission;

        if (! PermissionKey::isValid($value)) {
            throw new InvalidArgumentException("Invalid permission key [{$value}].");
        }

        $this->capabilities[$value] = [
            'permission' => $value,
            'label' => $label,
            'group' => $group,
        ];
    }

    /**
     * @param  class-string  $enumClass
     */
    public function registerEnum(string $enumClass, string $group): void
    {
        if (! is_subclass_of($enumClass, BackedEnum::class)) {
            throw new InvalidArgumentException("{$enumClass} must be a backed enum.");
        }

        if (! is_subclass_of($enumClass, DescribesPermission::class)) {
            throw new InvalidArgumentException("{$enumClass} must implement " . DescribesPermission::class . '.');
        }

        foreach ($enumClass::cases() as $case) {
            $this->registerCapability($case, $case->label(), $group);
        }
    }

    /**
     * @param  class-string  $modelClass
     * @return list<string>
     */
    public function modelActions(string $modelClass): array
    {
        return $this->modelActions[$modelClass] ?? [];
    }

    /**
     * @return array<class-string, list<string>>
     */
    public function allModelActions(): array
    {
        return $this->modelActions;
    }

    /**
     * @return array<string, array{permission: string, label: string, group: string}>
     */
    public function capabilities(): array
    {
        return $this->capabilities;
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function capabilitiesByGroup(): array
    {
        $grouped = [];

        foreach ($this->capabilities as $permission => $capability) {
            $grouped[$capability['group']][$permission] = $capability['label'];
        }

        return $grouped;
    }

    /**
     * @return list<string>
     */
    public function allPermissionNames(): array
    {
        $names = array_keys($this->capabilities);

        foreach ($this->modelActions as $modelClass => $actions) {
            foreach ($actions as $action) {
                $names[] = PermissionKey::forModel($modelClass, $action);
            }
        }

        return array_values(array_unique($names));
    }

    public function flush(): void
    {
        $this->modelActions = [];
        $this->capabilities = [];
    }
}
