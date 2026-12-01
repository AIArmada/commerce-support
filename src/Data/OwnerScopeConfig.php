<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Data;

final readonly class OwnerScopeConfig
{
    public const bool DEFAULT_ENABLED = false;

    public const bool DEFAULT_INCLUDE_GLOBAL = false;

    public const bool DEFAULT_AUTO_ASSIGN_ON_CREATE = true;

    public const string DEFAULT_OWNER_TYPE_COLUMN = 'owner_type';

    public const string DEFAULT_OWNER_ID_COLUMN = 'owner_id';

    public function __construct(
        public bool $enabled = self::DEFAULT_ENABLED,
        public bool $includeGlobal = self::DEFAULT_INCLUDE_GLOBAL,
        public ?RecordReference $owner = null,
        public string $ownerTypeColumn = self::DEFAULT_OWNER_TYPE_COLUMN,
        public string $ownerIdColumn = self::DEFAULT_OWNER_ID_COLUMN,
        public bool $autoAssignOnCreate = self::DEFAULT_AUTO_ASSIGN_ON_CREATE,
    ) {}
}
