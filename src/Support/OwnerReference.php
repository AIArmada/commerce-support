<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use AIArmada\CommerceSupport\Contracts\OwnerScopeIdentifiable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

final readonly class OwnerReference implements OwnerScopeIdentifiable
{
    public function __construct(
        private string $ownerType,
        private string | int $ownerId,
    ) {
        if ($ownerType === '' || (is_string($ownerId) && $ownerId === '')) {
            throw new InvalidArgumentException('Owner type and owner id must be non-empty.');
        }
    }

    public static function fromTypeAndId(?string $ownerType, string | int | null $ownerId): ?self
    {
        if ($ownerType === null && $ownerId === null) {
            return null;
        }

        if ($ownerType === null || $ownerId === null || $ownerType === '' || (is_string($ownerId) && $ownerId === '')) {
            throw new InvalidArgumentException('Owner type and owner id must both be present and non-empty, or both be null.');
        }

        return new self($ownerType, $ownerId);
    }

    public static function fromModel(Model $owner): self
    {
        $key = $owner->getKey();

        if (! is_string($key) && ! is_int($key)) {
            throw new InvalidArgumentException('Owner model key must be a string or integer.');
        }

        if ($key === '') {
            throw new InvalidArgumentException('Owner model key must not be empty.');
        }

        return new self($owner->getMorphClass(), $key);
    }

    public function getMorphClass(): string
    {
        return $this->ownerType;
    }

    public function getKey(): string | int
    {
        return $this->ownerId;
    }
}
