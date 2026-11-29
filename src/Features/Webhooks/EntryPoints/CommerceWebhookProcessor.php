<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Webhooks\EntryPoints;

use AIArmada\CommerceSupport\Features\Webhooks\Actions\ProcessWebhookCallAction;
use Spatie\WebhookClient\Jobs\ProcessWebhookJob;
use Spatie\WebhookClient\Models\WebhookCall;
use Throwable;

/**
 * Base webhook processor for commerce packages.
 *
 * Extend this class to implement package-specific webhook processing.
 *
 * @property WebhookCall $webhookCall
 *
 * @example
 * ```php
 * class ProcessChipWebhook extends CommerceWebhookProcessor
 * {
 *     protected function processEvent(string $eventType, array $payload): void
 *     {
 *         match($eventType) {
 *             'purchase.paid' => $this->handlePurchasePaid($payload),
 *             default => null,
 *         };
 *     }
 * }
 * ```
 */
abstract class CommerceWebhookProcessor extends ProcessWebhookJob
{
    /**
     * Process the webhook event.
     *
     * @param  array<string, mixed>  $payload
     */
    abstract protected function processEvent(string $eventType, array $payload): void;

    /**
     * Process the webhook.
     */
    final public function handle(): void
    {
        ProcessWebhookCallAction::run(
            webhookCall: $this->webhookCall,
            extractEventType: fn (array $payload): string => $this->extractEventType($payload),
            extractEventId: fn (array $payload): ?string => $this->extractEventId($payload),
            processEvent: function (string $eventType, array $payload): void {
                $this->processEvent($eventType, $payload);
            },
            extractOwner: fn (array $payload): array => $this->extractOwner($payload),
            claimAttributes: fn (WebhookCall $call, string $eventType, array $payload): array => $this->claimAttributes($call, $eventType, $payload),
            outcomeAttributes: fn (?Throwable $error, float $processingTimeMs): array => $this->outcomeAttributes($error, $processingTimeMs),
        );
    }

    /**
     * Extract the event type from the payload.
     *
     * Override this for different payload structures.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function extractEventType(array $payload): string
    {
        foreach (['event_type', 'event', 'type'] as $key) {
            $eventType = $payload[$key] ?? null;

            if (is_string($eventType) && $eventType !== '') {
                return $eventType;
            }
        }

        return 'unknown';
    }

    /**
     * Extract the provider event id from the canonical payload shape.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function extractEventId(array $payload): ?string
    {
        $candidates = [
            $payload['event_id'] ?? null,
            $payload['id'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_scalar($candidate) && (string) $candidate !== '') {
                return (string) $candidate;
            }
        }

        return null;
    }

    /**
     * Owner identity is opt-in. A processor must independently establish a
     * trusted owner; arbitrary provider payload keys are not credentials.
     *
     * @param  array<string, mixed>  $payload
     * @return array{0: string|null, 1: string|null}
     */
    protected function extractOwner(array $payload): array
    {
        return [null, null];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function claimAttributes(WebhookCall $call, string $eventType, array $payload): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    protected function outcomeAttributes(?Throwable $error, float $processingTimeMs): array
    {
        return [];
    }

    /**
     * Get the webhook call model.
     */
    protected function getWebhookCall(): WebhookCall
    {
        return $this->webhookCall;
    }
}
