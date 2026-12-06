<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Webhooks\Actions;

use AIArmada\CommerceSupport\Features\Webhooks\Api\WebhookRetries;
use AIArmada\CommerceSupport\Features\Webhooks\Api\WebhookRetryClaim;
use AIArmada\CommerceSupport\Features\Webhooks\Models\WebhookRecord;
use AIArmada\CommerceSupport\Support\OwnerScopeConfigFactory;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final readonly class RetryWebhookCalls implements WebhookRetries
{
    private const array CORE_COLUMNS = [
        'id', 'name', 'url', 'headers', 'payload', 'attachments', 'exception',
        'processed_at', 'status', 'failed_at', 'claim_token', 'retry_count',
        'last_retry_at', 'event_id', 'event_type', 'owner_type', 'owner_id',
        'owner_hash', 'created_at', 'updated_at',
    ];

    /** @param array<int, int> $schedule */
    public function claim(string $provider, string $ownerConfigKey, int $id, ?string $ownerType, ?string $ownerId, array $schedule, int $staleMinutes): ?WebhookRetryClaim
    {
        if ($provider === '' || $ownerConfigKey === '' || $id <= 0 || ($ownerType === null) !== ($ownerId === null)
            || $schedule === [] || array_keys($schedule) !== range(1, count($schedule)) || min($schedule) < 0 || $staleMinutes < 1) {
            throw new InvalidArgumentException('Invalid webhook retry selection or policy.');
        }

        $scope = OwnerScopeConfigFactory::fromConfig($ownerConfigKey);

        return DB::transaction(function () use ($provider, $id, $ownerType, $ownerId, $schedule, $staleMinutes, $scope): ?WebhookRetryClaim {
            $query = WebhookRecord::query()
                ->where('name', $provider)
                ->whereNotNull('event_type')
                ->where('event_type', '!=', '')
                ->whereNull('processed_at');

            if ($scope->enabled || $ownerType !== null) {
                $query->where('owner_type', $ownerType)
                    ->where('owner_id', $ownerId);
            }

            $record = $query->lockForUpdate()->find($id);
            if ($record === null) {
                return null;
            }

            $now = CarbonImmutable::now();
            $count = (int) $record->getAttribute('retry_count');
            if ($count < 0 || $count >= count($schedule) || ! $this->eligible($record, $now, $schedule[$count + 1], $staleMinutes)) {
                return null;
            }

            $token = (string) Str::uuid();
            if (! $record->forceFill([
                'status' => 'processing',
                'claim_token' => $token,
                'retry_count' => $count + 1,
                'last_retry_at' => $now,
            ])->save()) {
                throw new RuntimeException('Webhook retry claim was cancelled.');
            }

            $payload = $record->getAttribute('payload');
            $actualOwnerType = $record->getAttribute('owner_type');
            $actualOwnerId = $record->getAttribute('owner_id');

            return new WebhookRetryClaim(
                $provider,
                $id,
                $token,
                (string) $record->getAttribute('event_type'),
                is_array($payload) ? $payload : [],
                $actualOwnerType === null ? null : (string) $actualOwnerType,
                $actualOwnerId === null ? null : (string) $actualOwnerId,
            );
        });
    }

    /** @param array<string, scalar|null> $extensionAttributes */
    public function finish(WebhookRetryClaim $claim, ?string $errorClass, ?string $message, array $extensionAttributes = []): bool
    {
        if ($claim->provider === '' || $claim->id <= 0 || $claim->token === '' || ($errorClass === null) !== ($message === null)) {
            throw new InvalidArgumentException('Invalid webhook retry claim or outcome.');
        }

        foreach (array_keys($extensionAttributes) as $column) {
            if (preg_match('/^[a-z][a-z0-9_]*$/D', $column) !== 1 || in_array($column, self::CORE_COLUMNS, true)) {
                throw new InvalidArgumentException('Webhook outcome cannot override core delivery attributes.');
            }
        }

        $now = CarbonImmutable::now();
        $attributes = [
            ...$extensionAttributes,
            'status' => $errorClass === null ? 'processed' : 'failed',
            'claim_token' => null,
            'failed_at' => $errorClass === null ? null : $now,
            'exception' => $errorClass === null ? null : ['class' => $errorClass, 'message' => $message],
        ];

        if ($errorClass === null) {
            $attributes['processed_at'] = $now;
        }

        $record = new WebhookRecord;
        $record->forceFill($attributes);

        return WebhookRecord::query()
            ->whereKey($claim->id)
            ->where('name', $claim->provider)
            ->where('owner_type', $claim->ownerType)
            ->where('owner_id', $claim->ownerId)
            ->where('status', 'processing')
            ->where('claim_token', $claim->token)
            ->update($record->getDirty()) === 1;
    }

    private function eligible(WebhookRecord $record, CarbonImmutable $now, int $delay, int $staleMinutes): bool
    {
        $status = $record->getAttribute('status');
        if ($status === 'processing') {
            $updatedAt = $record->getAttribute('updated_at');

            return $updatedAt instanceof DateTimeInterface && $updatedAt <= $now->subMinutes($staleMinutes);
        }

        if ($status !== 'failed') {
            return false;
        }

        $lastRetryAt = $record->getAttribute('last_retry_at');

        return $lastRetryAt === null || ($lastRetryAt instanceof DateTimeInterface && CarbonImmutable::instance($lastRetryAt)->addSeconds($delay) <= $now);
    }
}
