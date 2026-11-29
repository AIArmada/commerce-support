---
title: Webhooks
---

# Webhooks

Commerce Support provides base classes for secure webhook handling, built on `spatie/laravel-webhook-client`. These utilities ensure consistent signature validation, idempotent processing, and proper error handling across all commerce packages.

Some gateways use HMAC/shared secrets, while others use asymmetric public-key verification. For example, CHIP Collect webhook signatures are verified with gateway-managed public keys, not a merchant-provided shared secret.

## Architecture

```
┌──────────────────────────────────────────────────────────────────┐
│                     Webhook Flow                                  │
├──────────────────────────────────────────────────────────────────┤
│                                                                   │
│   Incoming Request                                                │
│        │                                                          │
│        ▼                                                          │
│   CommerceWebhookProfile ──► Should process?                      │
│        │                                                          │
│        ▼                                                          │
│   CommerceSignatureValidator ──► Valid signature?                 │
│        │                                                          │
│        ▼                                                          │
│   WebhookCall (stored) ──► Queued for processing                  │
│        │                                                          │
│        ▼                                                          │
│   CommerceWebhookProcessor ──► Your processing logic              │
│                                                                   │
└──────────────────────────────────────────────────────────────────┘
```

## Quick Start

### 1. Configure Webhook Client

```php
// config/webhook-client.php
return [
    'configs' => [
        [
            'name' => 'payment-gateway',
            'signing_secret' => env('PAYMENT_WEBHOOK_SECRET'),
            'signature_header_name' => 'X-Signature',
            'signature_validator' => \App\Webhooks\PaymentGatewaySignatureValidator::class,
            'webhook_profile' => \AIArmada\CommerceSupport\Features\Webhooks\EntryPoints\CommerceWebhookProfile::class,
            'webhook_model' => \Spatie\WebhookClient\Models\WebhookCall::class,
            'process_webhook_job' => \App\Jobs\ProcessPaymentWebhook::class,
        ],
    ],
];
```

### 2. Create Processor

```php
use AIArmada\CommerceSupport\Features\Webhooks\EntryPoints\CommerceWebhookProcessor;

class ProcessPaymentWebhook extends CommerceWebhookProcessor
{
    protected function processEvent(string $eventType, array $payload): void
    {
        match ($eventType) {
            'payment.completed' => $this->handlePaymentCompleted($payload),
            'payment.failed' => $this->handlePaymentFailed($payload),
            'refund.created' => $this->handleRefundCreated($payload),
            default => null,
        };
    }

    private function handlePaymentCompleted(array $payload): void
    {
        $order = Order::where('payment_reference', $payload['id'])->first();

        if ($order && $order->status !== 'paid') {
            $order->markAsPaid();
        }
    }
}
```

### 3. Define Route

```php
// routes/web.php
Route::webhooks('webhooks/payment-gateway', 'payment-gateway');
```

## Signature Validation

### CommerceSignatureValidator

`CommerceSignatureValidator` is an abstract HMAC base. Create a concrete gateway validator that defines the signature header when your provider uses shared-secret signing:

```php
use AIArmada\CommerceSupport\Features\Webhooks\EntryPoints\CommerceSignatureValidator;

class PaymentGatewaySignatureValidator extends CommerceSignatureValidator
{
    protected function getSignatureHeader(): string
    {
        return 'X-Signature';
    }
}
```

The base validator rejects missing signatures, invalid signatures, and empty signing secrets. It signs the raw request body with HMAC-SHA256 by default and compares with `hash_equals()`.

For gateways with asymmetric signatures, provide a package-specific validator instead of extending `CommerceSignatureValidator`.

### Custom Validator

For gateways with different signature schemes:

```php
use Spatie\WebhookClient\SignatureValidator\SignatureValidator;
use Spatie\WebhookClient\WebhookConfig;
use Illuminate\Http\Request;

class StripeSignatureValidator implements SignatureValidator
{
    public function isValid(Request $request, WebhookConfig $config): bool
    {
        $signature = $request->header('Stripe-Signature');
        $payload = $request->getContent();

        try {
            \Stripe\Webhook::constructEvent(
                $payload,
                $signature,
                $config->signingSecret
            );
            return true;
        } catch (\Exception) {
            return false;
        }
    }
}
```

## Webhook Profile

### CommerceWebhookProfile

Controls which requests should be processed:

```php
use AIArmada\CommerceSupport\Features\Webhooks\EntryPoints\CommerceWebhookProfile;

class CommerceWebhookProfile implements WebhookProfile
{
    public function shouldProcess(Request $request): bool
    {
        // Always process if validation passes
        return true;
    }
}
```

### Custom Profile

Filter by event type or other criteria:

```php
use Spatie\WebhookClient\WebhookProfile\WebhookProfile;
use Illuminate\Http\Request;

class PaymentWebhookProfile implements WebhookProfile
{
    public function shouldProcess(Request $request): bool
    {
        $payload = $request->all();
        $eventType = $payload['event'] ?? $payload['type'] ?? null;

        // Only process payment-related events
        return str_starts_with($eventType, 'payment.');
    }
}
```

## Processing Webhooks

### Base Processor

Extend `CommerceWebhookProcessor` for common behavior:

```php
use AIArmada\CommerceSupport\Features\Webhooks\EntryPoints\CommerceWebhookProcessor;

class ProcessPaymentWebhook extends CommerceWebhookProcessor
{
    protected function processEvent(string $eventType, array $payload): void
    {
        match ($eventType) {
            'payment.completed' => $this->handlePaymentCompleted($payload),
            default => null,
        };
    }
}
```

The base job extracts the event type from `event_type`, `event`, or `type` (falling back to `'unknown'`) and the provider event id from `event_id` or `id`. It acquires a row lock, skips already-processed rows, deduplicates provider event IDs across webhook rows (falling back to a payload hash when the payload carries no event ID), calls `processEvent()`, then marks the `WebhookCall` as processed. Override `extractEventType()` / `extractEventId()` if your gateway uses different payload keys.

### Idempotent Processing

The base handler is idempotent at two levels:

**Row-level** — a `SELECT ... FOR UPDATE` lock plus `processed_at` check prevents a single row from being processed twice even under concurrent delivery.

**Provider-event level** — when the payload carries an event ID (`event_id` or `id`) the processor checks for another already-processed row with the same webhook name and event ID. The event type is matched strictly:

- The current payload's event type (whatever `extractEventType()` returns) is matched strictly: a candidate row must carry the **same** `event_type` column value. A row with the same event ID but a different event type (e.g. `payment.completed` vs `payment.refunded`) is **not** considered a duplicate and will be processed independently.
- If the current payload has **no** event type, `extractEventType()` returns `'unknown'`, so only rows that also carry `unknown` are treated as duplicates, preventing accidental suppression when a provider starts adding type fields in a later webhook version.
- If the payload has **no event ID**, the claim stamps a hash of the payload as the event identity instead, so identical redeliveries still deduplicate while genuinely different payloads process independently.
- Deduplication always uses the unique `(name, event_id, event_type, owner_hash)` key. The default processor is ownerless; processors may opt into owner-scoped deduplication only after independently establishing a trusted owner. Ownerless deliveries use a fixed sentinel. Failed or stale claims are superseded atomically, and claim tokens fence late outcomes. The 30-minute processing lease is a crash-recovery mechanism, not an exactly-once guarantee for arbitrary side effects: handlers must remain idempotent when a timed-out worker resumes.

You should still make your own domain writes idempotent inside `processEvent()` (for example, avoid double-marking paid orders):

```php
class ProcessPaymentWebhook extends CommerceWebhookProcessor
{
    protected function processEvent(string $eventType, array $payload): void
    {
        if ($eventType !== 'payment.completed') {
            return;
        }

        $paymentId = $payload['payment_id'];

        // Idempotency check
        $order = Order::where('payment_id', $paymentId)->first();

        if (! $order) {
            return; // Order not found
        }

        if ($order->status === 'paid') {
            return; // Already processed
        }

        // Safe to process
        $order->markAsPaid();
    }
}
```

### Error Handling

```php
use AIArmada\CommerceSupport\Exceptions\WebhookVerificationException;

class ProcessPaymentWebhook extends CommerceWebhookProcessor
{
    protected function processEvent(string $eventType, array $payload): void
    {
        if (! isset($payload['payment_id'])) {
            throw WebhookVerificationException::invalidPayload(
                gatewayName: 'payment-gateway',
                reason: 'Missing payment_id in webhook payload',
            );
        }

        // Process...
    }

    public function failed(\Throwable $exception): void
    {
        // Log failure
        Log::error('Webhook processing failed', [
            'webhook_id' => $this->webhookCall->id,
            'error' => $exception->getMessage(),
        ]);

        // Notify if needed
        if ($exception instanceof WebhookVerificationException) {
            // Alert security team
        }
    }
}
```

## WebhookPayload DTO

For structured payload handling in payment contexts:

```php
use AIArmada\CommerceSupport\Contracts\Payment\WebhookPayload;
use AIArmada\CommerceSupport\Contracts\Payment\PaymentStatus;

$payload = new WebhookPayload(
    eventType: 'payment.completed',
    paymentId: 'pi_xyz789',
    status: PaymentStatus::PAID,
    reference: 'INV-2501-000001',
    gatewayName: 'payment-gateway',
    occurredAt: now(),
    rawData: $webhookCall->payload,
);

// Use in handler
if ($payload->isPaymentSuccess()) {
    $this->completeOrder($payload->paymentId);
}
```

## Testing Webhooks

### Simulating Webhook Calls

```php
use Spatie\WebhookClient\Models\WebhookCall;

it('processes payment completed webhook', function () {
    $payload = [
        'event' => 'payment.completed',
        'payment_id' => 'pi_123',
        'amount' => 10000,
    ];

    $webhookCall = WebhookCall::create([
        'name' => 'payment-gateway',
        'url' => 'https://example.test/webhooks/payment-gateway',
        'headers' => [],
        'payload' => $payload,
        'exception' => null,
    ]);

    $job = new ProcessPaymentWebhook($webhookCall);
    $job->handle();

    expect(Order::where('payment_id', 'pi_123')->first())
        ->status->toBe('paid');
});
```

### Testing Signature Validation

For HMAC-based validators:

```php
it('validates webhook signature', function () {
    $payload = json_encode(['event' => 'test']);
    $secret = 'webhook_secret';
    $signature = hash_hmac('sha256', $payload, $secret);

    $response = $this
        ->withHeaders([
            'X-Signature' => $signature,
        ])
        ->postJson('/webhooks/payment-gateway', json_decode($payload, true));

    $response->assertOk();
});

it('rejects invalid signature', function () {
    $response = $this
        ->withHeaders([
            'X-Signature' => 'invalid',
        ])
        ->postJson('/webhooks/payment-gateway', ['event' => 'test']);

    $response->assertStatus(500);
});
```

For public-key or provider-specific schemes such as CHIP Collect, test against the gateway's real validator contract instead of generating an HMAC signature.

## Best Practices

1. **Always validate signatures** - Never skip signature validation in production
2. **Implement idempotency** - Webhooks may be delivered multiple times
3. **Use queued jobs** - Process webhooks asynchronously
4. **Log everything** - Store raw payloads for debugging
5. **Set appropriate retries** - Configure sensible retry policies
6. **Monitor failures** - Alert on repeated webhook failures
7. **Respond quickly** - Return 200 before heavy processing
