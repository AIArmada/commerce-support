<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Webhooks\Actions;

use AIArmada\CommerceSupport\Features\Webhooks\Api\UnlinkWebhookOrder;
use AIArmada\CommerceSupport\Features\Webhooks\Models\WebhookRecord;
use InvalidArgumentException;

final readonly class UnlinkWebhookOrderAction implements UnlinkWebhookOrder
{
    public function handle(string $provider, string $orderId, ?string $ownerType, ?string $ownerId): int
    {
        if ($provider === '' || $orderId === '' || ($ownerType === null) !== ($ownerId === null)) {
            throw new InvalidArgumentException('Webhook unlink requires a provider, order and complete owner identity.');
        }

        $record = new WebhookRecord;

        if (! $record->getConnection()->getSchemaBuilder()->hasColumn($record->getTable(), 'order_id')) {
            return 0;
        }

        return WebhookRecord::query()
            ->where('name', $provider)
            ->where('order_id', $orderId)
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->update(['order_id' => null]);
    }
}
