<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Webhooks;

use AIArmada\CommerceSupport\Features\Webhooks\Actions\RetainWebhookCalls;
use AIArmada\CommerceSupport\Features\Webhooks\Actions\RetryWebhookCalls;
use AIArmada\CommerceSupport\Features\Webhooks\Actions\UnlinkWebhookOrderAction;
use AIArmada\CommerceSupport\Features\Webhooks\Api\UnlinkWebhookOrder;
use AIArmada\CommerceSupport\Features\Webhooks\Api\WebhookRetention;
use AIArmada\CommerceSupport\Features\Webhooks\Api\WebhookRetries;
use Illuminate\Support\ServiceProvider;

final class FeatureServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(UnlinkWebhookOrder::class, UnlinkWebhookOrderAction::class);
        $this->app->bind(WebhookRetention::class, RetainWebhookCalls::class);
        $this->app->bind(WebhookRetries::class, RetryWebhookCalls::class);
    }
}
