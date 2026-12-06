<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Webhooks\Actions;

use AIArmada\CommerceSupport\Features\Webhooks\Api\WebhookRetention;
use AIArmada\CommerceSupport\Features\Webhooks\Models\WebhookRecord;
use AIArmada\CommerceSupport\Support\OwnerScopeConfigFactory;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

final readonly class RetainWebhookCalls implements WebhookRetention
{
    public function count(string $provider, string $ownerConfigKey, DateTimeImmutable $cutoff, string $status, ?string $ownerType, ?string $ownerId): int
    {
        return $this->query($provider, $ownerConfigKey, $cutoff, $status, $ownerType, $ownerId)->count();
    }

    public function delete(string $provider, string $ownerConfigKey, DateTimeImmutable $cutoff, string $status, ?string $ownerType, ?string $ownerId): int
    {
        return $this->query($provider, $ownerConfigKey, $cutoff, $status, $ownerType, $ownerId)->delete();
    }

    /** @return Builder<WebhookRecord> */
    private function query(string $provider, string $ownerConfigKey, DateTimeImmutable $cutoff, string $status, ?string $ownerType, ?string $ownerId): Builder
    {
        if ($provider === '' || $ownerConfigKey === '' || ($ownerType === null) !== ($ownerId === null) || ! in_array($status, ['processed', 'failed', 'superseded', 'all'], true) || $cutoff >= CarbonImmutable::now()) {
            throw new InvalidArgumentException('A provider, past cutoff date, complete owner identity and valid webhook status are required.');
        }

        $query = WebhookRecord::query()
            ->where('name', $provider)
            ->where('created_at', '<', $cutoff)
            ->where('status', '!=', 'processing');

        $scope = OwnerScopeConfigFactory::fromConfig($ownerConfigKey);
        if ($scope->enabled || $ownerType !== null) {
            $query->where('owner_type', $ownerType)
                ->where('owner_id', $ownerId);
        }

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        return $query;
    }
}
