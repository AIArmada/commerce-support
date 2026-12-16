<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use AIArmada\CommerceSupport\Data\OwnerScopeConfig;
use AIArmada\CommerceSupport\Support\OwnerTuple\OwnerTupleColumns;
use AIArmada\CommerceSupport\Support\OwnerTuple\OwnerTupleParser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * @template TModel of Model
 */
final class OwnerBatchRunner
{
    /**
     * @param  class-string<TModel>|list<class-string<TModel>>  $modelClasses  Model(s) to discover owner tuples from
     * @param  string|null  $configKey  Package owner configuration key for models without explicit scope configuration.
     */
    public function __construct(
        private readonly string | array $modelClasses,
        private readonly ?string $configKey = null,
    ) {}

    public function run(callable $callback): mixed
    {
        $ownerDisabled = $this->isOwnerDisabled();

        if (OwnerContext::isExplicitGlobal()) {
            return $callback();
        }

        $owner = OwnerContext::resolve();
        if ($owner !== null) {
            return $callback();
        }

        $owners = $ownerDisabled ? collect() : $this->discoverOwners();

        if ($owners->isEmpty()) {
            return OwnerContext::withOwner(null, $callback);
        }

        return $this->runForOwners($owners, $callback);
    }

    /**
     * @return Collection<int, mixed>
     */
    public function forEach(callable $callback): Collection
    {
        $ownerDisabled = $this->isOwnerDisabled();

        if (OwnerContext::isExplicitGlobal()) {
            return collect([$callback()]);
        }

        $owner = OwnerContext::resolve();
        if ($owner !== null) {
            return collect([$callback()]);
        }

        if ($ownerDisabled) {
            return collect([OwnerContext::withOwner(null, $callback)]);
        }

        return $this->forEachAcrossOwners($callback);
    }

    /**
     * @return Collection<int, mixed>
     */
    public function forEachAcrossOwners(callable $callback): Collection
    {
        $owners = $this->isOwnerDisabled() ? collect() : $this->discoverOwners();

        if ($owners->isEmpty()) {
            return collect([OwnerContext::withOwner(null, $callback)]);
        }

        return $this->collectForOwners($owners, $callback);
    }

    private function isOwnerDisabled(): bool
    {
        foreach ($this->ownerScopeConfigs() as $config) {
            if ($config->enabled) {
                return false;
            }
        }

        return true;
    }

    /**
     * Discover, validate, and resolve every distinct owner tuple.
     *
     * The tuple scan streams via cursor; structural validation and owner
     * existence checks all run here so a malformed or orphaned tuple fails
     * fast before any callback executes.
     *
     * @return Collection<int, ?Model> Resolved owners (null = explicit global, deduplicated).
     */
    private function discoverOwners(): Collection
    {
        /** @var list<Model|null> $owners */
        $owners = [];
        $seen = [];
        $seenGlobal = false;

        foreach ((array) $this->modelClasses as $modelClass) {
            $config = $this->ownerScopeConfig($modelClass);

            if (! $config->enabled) {
                continue;
            }

            /** @var TModel $model */
            $model = new $modelClass;
            $columns = new OwnerTupleColumns($config->ownerTypeColumn, $config->ownerIdColumn);

            $rows = $model->getConnection()->table($model->getTable())
                ->select([$columns->ownerTypeColumn, $columns->ownerIdColumn])
                ->distinct()
                ->orderBy($columns->ownerTypeColumn)
                ->orderBy($columns->ownerIdColumn)
                ->cursor();

            foreach ($rows as $row) {
                $parsed = OwnerTupleParser::fromRow($row, $columns);

                if ($parsed->isExplicitGlobal()) {
                    if ($seenGlobal) {
                        continue;
                    }

                    $seenGlobal = true;
                    $owners[] = null;

                    continue;
                }

                $key = $parsed->owner_type . ':' . $parsed->owner_id;

                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
                $owners[] = $parsed->toOwnerModelOrFail();
            }
        }

        return collect($owners);
    }

    /**
     * @param  Collection<int, ?Model>  $owners
     */
    private function runForOwners(Collection $owners, callable $callback): mixed
    {
        $results = $this->collectForOwners($owners, $callback);

        return $this->reduce($results);
    }

    /**
     * @param  Collection<int, ?Model>  $owners
     * @return Collection<int, mixed>
     */
    private function collectForOwners(Collection $owners, callable $callback): Collection
    {
        return OwnerScopeOverride::withoutIncludeGlobal(function () use ($owners, $callback): Collection {
            $results = [];

            foreach ($owners as $owner) {
                $results[] = OwnerContext::withOwner($owner, $callback);
            }

            return collect($results);
        });
    }

    /** @return iterable<OwnerScopeConfig> */
    private function ownerScopeConfigs(): iterable
    {
        $modelClasses = (array) $this->modelClasses;

        if ($modelClasses === []) {
            yield OwnerScopeConfigFactory::fromConfig($this->configKey);

            return;
        }

        foreach ($modelClasses as $modelClass) {
            yield $this->ownerScopeConfig($modelClass);
        }
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function ownerScopeConfig(string $modelClass): OwnerScopeConfig
    {
        return method_exists($modelClass, 'ownerScopeConfig')
            ? OwnerScopeConfigFactory::forModelClass($modelClass)
            : OwnerScopeConfigFactory::fromConfig($this->configKey);
    }

    private function reduce(Collection $results): mixed
    {
        if ($results->isEmpty()) {
            return null;
        }

        if ($results->every(fn (mixed $r): bool => is_int($r))) {
            return $results->sum();
        }

        if ($results->every(fn (mixed $r): bool => is_array($r))) {
            return $results->reduce(function (?array $carry, array $result): array {
                if ($carry === null) {
                    return $result;
                }

                foreach ($result as $key => $value) {
                    if (! is_int($value) && ! is_float($value)) {
                        continue;
                    }

                    $current = $carry[$key] ?? 0;

                    $carry[$key] = is_int($current) || is_float($current) ? $current + $value : $value;
                }

                return $carry;
            });
        }

        return $results->first(fn (mixed $r): bool => $r !== null) ?? $results->last();
    }
}
