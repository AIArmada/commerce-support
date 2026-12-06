<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\SlugRedirects\Actions;

use AIArmada\CommerceSupport\Features\SlugRedirects\Api\FirstSlugVisitReader;
use AIArmada\CommerceSupport\Features\SlugRedirects\Models\SlugRedirect;
use AIArmada\CommerceSupport\Features\SlugRedirects\Support\SlugRedirectGraph;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

final readonly class RecordSlugRedirectAction
{
    public function __construct(
        private SlugRedirectGraph $graph,
        private SaveSlugRedirectAction $save,
        private ?FirstSlugVisitReader $visits = null,
    ) {}

    public function execute(Model $target, string $destinationSlug, string $destinationPath, ?string $sourceSlug = null, ?string $sourcePath = null, bool $requiresVisitedSource = false): bool
    {
        return (new SlugRedirect)->getConnection()->transaction(function () use ($target, $destinationSlug, $destinationPath, $sourceSlug, $sourcePath, $requiresVisitedSource): bool {
            $this->graph->assertTarget($target);
            $this->graph->lock($target->getConnection());
            $this->graph->assertSlug($destinationSlug);
            $this->graph->assertPath($destinationPath);

            $reclaimed = SlugRedirect::query()->where('source_path', $destinationPath)->first();

            if ($reclaimed !== null && ($reclaimed->redirectable_type !== $target->getMorphClass() || $reclaimed->redirectable_id !== (string) $target->getKey())) {
                throw new InvalidArgumentException('The canonical path belongs to another redirectable record.');
            }

            $changed = SlugRedirect::query()->forRedirectable($target)->where('source_path', $destinationPath)->delete() > 0;
            $updated = SlugRedirect::query()->forRedirectable($target)
                ->where(static fn ($query) => $query->where('destination_slug', '!=', $destinationSlug)->orWhere('destination_path', '!=', $destinationPath))
                ->update(['destination_slug' => $destinationSlug, 'destination_path' => $destinationPath]);

            if ($sourceSlug === null || $sourcePath === null || $sourcePath === $destinationPath) {
                return $changed || $updated > 0;
            }

            $firstVisitedAt = $this->visits?->firstVisitedAt($sourcePath);

            if ($requiresVisitedSource && $firstVisitedAt === null) {
                return $changed || $updated > 0;
            }

            $existing = SlugRedirect::query()->where('source_path', $sourcePath)->first();
            $this->graph->assertDestination($target, $sourcePath, $destinationPath);
            $this->save->execute($target, $sourceSlug, $sourcePath, $destinationSlug, $destinationPath, $existing?->id, $firstVisitedAt);

            return true;
        });
    }
}
