<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\SlugRedirects\Actions;

use AIArmada\CommerceSupport\Features\SlugRedirects\Models\SlugRedirect;
use AIArmada\CommerceSupport\Features\SlugRedirects\Support\SlugRedirectGraph;
use Illuminate\Support\Str;

final readonly class DeleteSlugRedirectAction
{
    public function __construct(private SlugRedirectGraph $graph) {}

    public function execute(string $id): bool
    {
        if (! Str::isUuid($id)) {
            return false;
        }

        $connection = (new SlugRedirect)->getConnection();

        return $connection->transaction(function () use ($connection, $id): bool {
            $this->graph->lock($connection);

            $redirect = SlugRedirect::query()->whereKey($id)->lockForUpdate()->first();

            return $redirect !== null && $redirect->delete() === true;
        });
    }
}
