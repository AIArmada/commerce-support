<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\SlugRedirects\Actions;

use AIArmada\CommerceSupport\Features\SlugRedirects\Models\SlugRedirect;
use AIArmada\CommerceSupport\Features\SlugRedirects\Support\SlugRedirectGraph;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use RuntimeException;

final readonly class SaveSlugRedirectAction
{
    public function __construct(private SlugRedirectGraph $graph) {}

    public function execute(Model $target, string $sourceSlug, string $sourcePath, string $destinationSlug, string $destinationPath, ?string $id = null, ?CarbonImmutable $firstVisitedAt = null): SlugRedirect
    {
        return (new SlugRedirect)->getConnection()->transaction(function () use ($target, $sourceSlug, $sourcePath, $destinationSlug, $destinationPath, $id, $firstVisitedAt): SlugRedirect {
            $this->graph->assertTarget($target);
            $this->graph->lock($target->getConnection());
            $this->graph->assertSlug($sourceSlug);
            $this->graph->assertSlug($destinationSlug);
            $this->graph->assertDestination($target, $sourcePath, $destinationPath);

            $redirect = $id === null ? new SlugRedirect : SlugRedirect::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if (SlugRedirect::query()->where('source_path', $sourcePath)->when($id !== null, static fn ($query) => $query->whereKeyNot($id))->exists()) {
                throw new InvalidArgumentException('The redirect source path is already in use.');
            }

            if (SlugRedirect::query()->where('destination_path', $sourcePath)->exists()) {
                throw new InvalidArgumentException('A redirect source cannot be an existing redirect destination.');
            }

            $redirect->fill([
                'source_slug' => $sourceSlug,
                'source_path' => $sourcePath,
                'destination_slug' => $destinationSlug,
                'destination_path' => $destinationPath,
            ]);
            $redirect->redirectable()->associate($target);
            $redirect->first_visited_at ??= $firstVisitedAt;

            if (! $redirect->save()) {
                throw new RuntimeException($id === null ? 'Slug redirect creation was cancelled.' : 'Slug redirect update failed.');
            }

            return $redirect;
        });
    }
}
