<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Webhooks\Api;

interface WebhookRetries
{
    /** @param array<int, int> $schedule */
    public function claim(string $provider, string $ownerConfigKey, int $id, ?string $ownerType, ?string $ownerId, array $schedule, int $staleMinutes): ?WebhookRetryClaim;

    /** @param array<string, scalar|null> $extensionAttributes */
    public function finish(WebhookRetryClaim $claim, ?string $errorClass, ?string $message, array $extensionAttributes = []): bool;
}
