<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\SlugRedirects\Actions;

use AIArmada\CommerceSupport\Data\RecordReference;
use AIArmada\CommerceSupport\Features\SlugRedirects\Models\SlugRedirect;
use AIArmada\CommerceSupport\Features\SlugRedirects\Support\SlugRedirectGraph;
use Illuminate\Support\Str;

final readonly class PurgeSlugRedirectsAction
{
    public function __construct(private SlugRedirectGraph $graph) {}

    public function execute(RecordReference $target): int
    {
        if (! Str::isUuid($target->id)) {
            return 0;
        }

        $connection = (new SlugRedirect)->getConnection();

        return $connection->transaction(function () use ($connection, $target): int {
            $this->graph->lock($connection);

            return SlugRedirect::query()->where('redirectable_type', $target->type)->where('redirectable_id', $target->id)->delete();
        });
    }
}
