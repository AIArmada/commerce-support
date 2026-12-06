<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\SlugRedirects\Api;

use Carbon\CarbonImmutable;

interface FirstSlugVisitReader
{
    public function firstVisitedAt(string $path): ?CarbonImmutable;
}
