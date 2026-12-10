<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\SignedDownloads;

use AIArmada\CommerceSupport\Features\SignedDownloads\Api\SignedDownloadApi;
use Illuminate\Support\ServiceProvider;

final class FeatureServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SignedDownloadApi::class, SignedDownloadService::class);
    }
}
