<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\ReferenceData;

use AIArmada\CommerceSupport\Features\ReferenceData\Api\ReferenceDataApi;
use AIArmada\CommerceSupport\Features\ReferenceData\Queries\EloquentReferenceDataApi;
use Illuminate\Support\ServiceProvider;

final class FeatureServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ReferenceDataApi::class, EloquentReferenceDataApi::class);
    }
}
