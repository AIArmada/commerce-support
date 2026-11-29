<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Webhooks\Actions;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\WebhookClient\Models\WebhookCall;
use Throwable;

final class ProcessWebhookCallAction
{
    use AsAction;

    /**
     * Minutes after which a `processing` claim is considered stale (the worker
     * died without recording an outcome) and may be reclaimed.
     */
    private const STALE_PROCESSING_MINUTES = 30;

    private const MAX_COLLISION_RETRIES = 5;

    /**
     * Canonical owner key for the dedup unique.
     *
     * Ownerless deliveries hash to a fixed sentinel instead of null: null
     * never collides in a unique index, so concurrent ownerless duplicates
     * would both claim and both process. The sentinel input is
     * domain-separated from 'owner:{type}|{id}' and cannot overlap a real
     * owner hash.
     *
     * @param  array{0: string|null, 1: string|null}  $owner
     */
    public static function ownerHashFor(array $owner): string
    {
        [$type, $id] = $owner;

        if ($type === null || $id === null) {
            return hash('sha256', 'commerce-support:ownerless-webhook-delivery');
        }

        return hash('sha256', 'owner:' . $type . '|' . $id);
    }

    /**
     * Stable identity for deliveries without a provider event id.
     *
     * @param  array<string, mixed>  $payload
     */
    private static function payloadHash(array $payload): string
    {
        $encoded = json_encode($payload);

        return hash('sha256', $encoded === false ? serialize($payload) : $encoded);
    }

    /**
     * @param  callable(array<string, mixed>): string  $extractEventType
     * @param  callable(array<string, mixed>): (string|null)  $extractEventId
     * @param  callable(string, array<string, mixed>): void  $processEvent
     * @param  (callable(array<string, mixed>): array{0: string|null, 1: string|null})|null  $extractOwner
     * @param  (callable(WebhookCall, string, array<string, mixed>): array<string, mixed>)|null  $claimAttributes
     * @param  (callable(?Throwable, float): array<string, mixed>)|null  $outcomeAttributes
     */
    public function handle(
        WebhookCall $webhookCall,
        callable $extractEventType,
        callable $extractEventId,
        callable $processEvent,
        ?callable $extractOwner = null,
        ?callable $claimAttributes = null,
        ?callable $outcomeAttributes = null,
    ): void {
        if ($webhookCall->getAttribute('processed_at') !== null || $webhookCall->getAttribute('status') === 'superseded') {
            return;
        }

        $startedAt = hrtime(true);
        $payload = $webhookCall->payload ?? [];

        try {
            $eventType = $extractEventType($payload);
            [$ownerType, $ownerId] = $extractOwner !== null ? $extractOwner($payload) : [null, null];
            $identity = [
                'event_type' => self::boundedIdentity($eventType),
                'event_id' => self::boundedIdentity($extractEventId($payload) ?? self::payloadHash($payload)),
                'owner_type' => $ownerType,
                'owner_id' => $ownerId,
                'owner_hash' => self::ownerHashFor([$ownerType, $ownerId]),
            ];
        } catch (Throwable $e) {
            report($e);
            $attributes = array_merge(
                $outcomeAttributes !== null ? $outcomeAttributes($e, (hrtime(true) - $startedAt) / 1_000_000) : [],
                self::failureAttributes($e),
            );
            $failedCall = clone $webhookCall;
            $failedCall->forceFill($attributes);
            WebhookCall::query()->whereKey($failedCall->getKey())
                ->whereNull('processed_at')
                ->whereNull('claim_token')
                ->whereIn('status', ['pending', 'failed'])
                ->update($failedCall->getDirty());

            throw $e;
        }

        $claim = $this->claim($webhookCall, $eventType, $payload, $identity, $claimAttributes);

        if ($claim === null) {
            return;
        }

        $fresh = $claim;

        try {
            $processEvent($eventType, $payload);
        } catch (Throwable $e) {
            report($e);

            self::finishClaim($fresh, array_merge(
                $outcomeAttributes !== null ? $outcomeAttributes($e, (hrtime(true) - $startedAt) / 1_000_000) : [],
                self::failureAttributes($e),
            ));

            throw $e;
        }

        self::finishClaim($fresh, array_merge(
            $outcomeAttributes !== null ? $outcomeAttributes(null, (hrtime(true) - $startedAt) / 1_000_000) : [],
            [
                'status' => 'processed',
                'processed_at' => CarbonImmutable::now(),
                'failed_at' => null,
                'exception' => null,
            ],
        ));
    }

    /** @param array<string, mixed> $attributes */
    public static function finishClaim(WebhookCall $call, array $attributes): bool
    {
        $token = $call->getAttribute('claim_token');

        if (! is_string($token) || $token === '') {
            return false;
        }

        $call = clone $call;
        $call->forceFill(array_merge($attributes, ['claim_token' => null]));

        return WebhookCall::query()
            ->whereKey($call->getKey())
            ->where('status', 'processing')
            ->where('claim_token', $token)
            ->update($call->getDirty()) === 1;
    }

    /** @return array<string, mixed> */
    private static function failureAttributes(Throwable $e): array
    {
        return [
            'status' => 'failed',
            'failed_at' => CarbonImmutable::now(),
            'exception' => ['class' => $e::class, 'message' => Str::limit($e->getMessage(), 2000)],
        ];
    }

    private static function boundedIdentity(string $value): string
    {
        return mb_strlen($value, '8bit') > 191 || str_starts_with($value, 'sha256:') || str_starts_with($value, 'superseded:')
            ? 'sha256:' . hash('sha256', $value)
            : $value;
    }

    /**
     * Claim the row for processing in a short row-locked transaction.
     *
     * Cross-delivery deduplication is enforced by the
     * UNIQUE(name, event_id, event_type, owner_hash) constraint: the loser
     * of a concurrent claim marks itself processed as a duplicate without
     * running side effects. Every stamped member is non-null — deliveries
     * without a provider event id fall back to a payload hash, and
     * deliveries without an owner identity hash to the ownerless sentinel
     * — because null never collides in a unique index. The same index
     * also arbitrates sequential redeliveries.
     *
     * @param  array<string, mixed>  $payload
     * @param  array{event_type: string, event_id: string, owner_type: string|null, owner_id: string|null, owner_hash: string}  $identity
     * @param  (callable(WebhookCall, string, array<string, mixed>): array<string, mixed>)|null  $claimAttributes
     */
    private function claim(
        WebhookCall $webhookCall,
        string $eventType,
        array $payload,
        array $identity,
        ?callable $claimAttributes,
        int $collisionRetries = 0,
    ): ?WebhookCall {
        try {
            return DB::transaction(function () use ($webhookCall, $eventType, $payload, $identity, $claimAttributes, $collisionRetries): ?WebhookCall {
                /** @var WebhookCall|null $locked */
                $locked = WebhookCall::query()
                    ->whereKey($webhookCall->getKey())
                    ->lockForUpdate()
                    ->first();

                if (! $locked instanceof WebhookCall) {
                    return null;
                }

                if ($locked->getAttribute('processed_at') !== null || $locked->getAttribute('status') === 'superseded') {
                    return null;
                }

                if ($locked->getAttribute('status') === 'processing' && $this->isStaleClaim($locked) === false) {
                    return null;
                }

                if ($collisionRetries > 0 && $this->releaseFailedHolder($locked, $identity) === false) {
                    $this->markProcessedAsDuplicate($locked, $identity);

                    return null;
                }

                $locked->forceFill(array_merge(
                    $claimAttributes !== null ? $claimAttributes($locked, $eventType, $payload) : [],
                    $identity,
                    ['status' => 'processing', 'claim_token' => (string) Str::uuid()],
                ))->save();

                return $locked;
            });
        } catch (QueryException $e) {
            if (! $this->isUniqueViolation($e)) {
                throw $e;
            }

            if ($collisionRetries >= self::MAX_COLLISION_RETRIES) {
                if ($this->settleDuplicate($webhookCall, $identity)) {
                    return null;
                }

                throw $e;
            }

            return $this->claim($webhookCall, $eventType, $payload, $identity, $claimAttributes, $collisionRetries + 1);
        }
    }

    /** @param  array{event_type: string, event_id: string, owner_type: string|null, owner_id: string|null, owner_hash: string}  $identity */
    private function settleDuplicate(WebhookCall $call, array $identity): bool
    {
        return DB::transaction(function () use ($call, $identity): bool {
            $locked = WebhookCall::query()->whereKey($call->getKey())->lockForUpdate()->first();

            if (($locked instanceof WebhookCall) === false || $locked->getAttribute('processed_at') !== null || $locked->getAttribute('status') === 'superseded') {
                return true;
            }

            if ($locked->getAttribute('status') === 'processing' && $this->isStaleClaim($locked) === false) {
                return true;
            }

            $holder = $this->findHolder($locked, $identity);

            if (($holder instanceof WebhookCall) === false || $this->isReclaimable($holder)) {
                return false;
            }

            $this->markProcessedAsDuplicate($locked, $identity);

            return true;
        });
    }

    /**
     * Resolve a unique-key collision inside the claimant's transaction.
     *
     * Superseding the failed holder and claiming its key commit together.
     * If another transaction has already moved the key, try the write again.
     *
     * @param  array{event_type: string, event_id: string, owner_type: string|null, owner_id: string|null, owner_hash: string}  $identity
     */
    private function releaseFailedHolder(WebhookCall $webhookCall, array $identity): bool
    {
        $holder = $this->findHolder($webhookCall, $identity);

        if (! $holder instanceof WebhookCall) {
            return true;
        }

        if (! $this->isReclaimable($holder)) {
            return false;
        }

        $holder->forceFill([
            'status' => 'superseded',
            'claim_token' => null,
            'event_id' => 'superseded:' . hash('sha256', (string) $holder->getKey() . ':' . microtime(true)),
        ])->save();

        return true;
    }

    /** @param  array{event_type: string, event_id: string, owner_type: string|null, owner_id: string|null, owner_hash: string}  $identity */
    private function findHolder(WebhookCall $webhookCall, array $identity): ?WebhookCall
    {
        return WebhookCall::query()
            ->where('name', $webhookCall->name)
            ->whereKeyNot($webhookCall->getKey())
            ->where('event_id', $identity['event_id'])
            ->where('event_type', $identity['event_type'])
            ->where('owner_hash', $identity['owner_hash'])
            ->lockForUpdate()
            ->first();
    }

    private function isReclaimable(WebhookCall $holder): bool
    {
        $status = $holder->getAttribute('status');

        return $holder->getAttribute('processed_at') === null
            && ($status === 'failed' || ($status === 'processing' && $this->isStaleClaim($holder)));
    }

    private function isStaleClaim(WebhookCall $locked): bool
    {
        $updatedAt = $locked->getAttribute('updated_at');

        if (! $updatedAt instanceof CarbonImmutable && ! $updatedAt instanceof DateTimeInterface) {
            return true;
        }

        return CarbonImmutable::parse($updatedAt)->lessThan(
            CarbonImmutable::now()->subMinutes(self::STALE_PROCESSING_MINUTES)
        );
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $state = (string) ($e->errorInfo[0] ?? $e->getCode());

        return $state === '23505' || ($state === '23000'
            && preg_match('/unique|duplicate/i', (string) ($e->errorInfo[2] ?? '')) === 1);
    }

    /**
     * Mark a duplicate delivery processed without keeping the claim stamps.
     *
     * Clear dedup stamps but preserve trusted owner attribution for pruning.
     * Duplicate rows remain excluded from delivery metrics.
     *
     * @param  array{event_type: string, event_id: string, owner_type: string|null, owner_id: string|null, owner_hash: string}  $identity
     */
    private function markProcessedAsDuplicate(WebhookCall $call, array $identity): void
    {
        $call->forceFill([
            'status' => 'processed',
            'processed_at' => CarbonImmutable::now(),
            'event_id' => null,
            'event_type' => null,
            'owner_type' => $identity['owner_type'],
            'owner_id' => $identity['owner_id'],
            'owner_hash' => null,
            'claim_token' => null,
            'failed_at' => null,
            'exception' => null,
        ])->save();
    }
}
