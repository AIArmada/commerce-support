<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\SlugRedirects\Actions;

use AIArmada\CommerceSupport\Features\SlugRedirects\Models\SlugRedirect;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final readonly class MarkSlugRedirectUsedAction
{
    public function execute(string $id): bool
    {
        return Str::isUuid($id) && SlugRedirect::query()->whereKey($id)->increment('redirect_count', 1, ['last_redirected_at' => CarbonImmutable::now()]) > 0;
    }
}
