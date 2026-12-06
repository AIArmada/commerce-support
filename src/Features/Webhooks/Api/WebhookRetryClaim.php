<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Webhooks\Api;

final readonly class WebhookRetryClaim
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        public string $provider,
        public int $id,
        public string $token,
        public string $eventType,
        public array $payload,
        public ?string $ownerType,
        public ?string $ownerId,
    ) {}
}
