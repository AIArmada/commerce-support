<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Webhooks\Api;

use DateTimeImmutable;

interface WebhookRetention
{
    public function count(string $provider, string $ownerConfigKey, DateTimeImmutable $cutoff, string $status, ?string $ownerType, ?string $ownerId): int;

    public function delete(string $provider, string $ownerConfigKey, DateTimeImmutable $cutoff, string $status, ?string $ownerType, ?string $ownerId): int;
}
