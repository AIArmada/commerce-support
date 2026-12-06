<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\SlugRedirects\Actions;

use AIArmada\CommerceSupport\Features\SlugRedirects\Models\SlugRedirect;
use AIArmada\CommerceSupport\Features\SlugRedirects\Support\SlugRedirectGraph;

final readonly class ResolveSlugRedirectAction
{
    public function __construct(private SlugRedirectGraph $graph) {}

    public function execute(string $sourcePath): ?SlugRedirect
    {
        $this->graph->assertPath($sourcePath);

        $redirect = SlugRedirect::query()->where('source_path', $sourcePath)->first();

        if ($redirect === null || $redirect->destination_path === $sourcePath || SlugRedirect::query()->where('source_path', $redirect->destination_path)->exists()) {
            return null;
        }

        $this->graph->assertPath($redirect->destination_path);

        return $redirect;
    }
}
