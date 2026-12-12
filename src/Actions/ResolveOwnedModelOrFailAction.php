<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Actions;

use AIArmada\CommerceSupport\Data\OwnerScopeConfig;
use AIArmada\CommerceSupport\Support\OwnerContext;
use AIArmada\CommerceSupport\Support\OwnerQuery;
use AIArmada\CommerceSupport\Support\OwnerScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Lorisleiva\Actions\Concerns\AsAction;

final class ResolveOwnedModelOrFailAction
{
    use AsAction;

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @return TModel
     */
    public function handle(
        string $modelClass,
        int | string $id,
        Model | string | null $owner = OwnerContext::CURRENT,
        bool $includeGlobal = false,
        ?string $message = null,
        bool $lockForUpdate = false,
    ): Model {
        $query = $this->ownedQuery($modelClass, $owner, $includeGlobal);

        if (in_array(HasUuids::class, class_uses_recursive($query->getModel()), true) && (! is_string($id) || ! Str::isUuid($id))) {
            throw new AuthorizationException($message ?? 'Referenced record is not accessible in the current owner scope.');
        }

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $model = $query->whereKey($id)->first();

        if ($model !== null) {
            return $model;
        }

        throw new AuthorizationException($message ?? 'Referenced record is not accessible in the current owner scope.');
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  list<string>  $ids
     */
    public function lockAll(string $modelClass, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $query = $this->ownedQuery($modelClass, OwnerContext::CURRENT, false);

        $model = $query->getModel();

        if (in_array(HasUuids::class, class_uses_recursive($model), true) && in_array($model->getKeyName(), $model->uniqueIds(), true)) {
            foreach ($ids as $id) {
                if (! Str::isUuid($id)) {
                    throw new AuthorizationException('Referenced record is not accessible in the current owner scope.');
                }
            }

            $ids = array_map(mb_strtolower(...), $ids);
        }

        $key = $model->getQualifiedKeyName();
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_STRING);

        foreach (array_chunk($ids, 200) as $chunk) {
            $chunkQuery = clone $query;
            $records = $chunkQuery->whereKey($chunk)->orderBy($key)->lockForUpdate()->get([$key]);

            if ($records->count() !== count($chunk)) {
                throw new AuthorizationException('Referenced record is not accessible in the current owner scope.');
            }
        }
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @return Builder<TModel>
     */
    private function ownedQuery(string $modelClass, Model | string | null $owner, bool $includeGlobal): Builder
    {
        /** @var Builder<TModel> $query */
        $query = $modelClass::query();

        /** @var OwnerScopeConfig|null $config */
        $config = null;

        if (method_exists($modelClass, 'ownerScopeConfig')) {
            /** @var OwnerScopeConfig $resolved */
            $resolved = $modelClass::ownerScopeConfig();
            $config = $resolved;

            if (! $config->enabled) {
                throw new InvalidArgumentException(sprintf(
                    '%s has owner scoping disabled. Do not use OwnerWriteGuard on models that opt out of owner scoping.',
                    $modelClass,
                ));
            }
        }

        if ($owner === OwnerContext::CURRENT) {
            $owner = $config !== null ? OwnerContext::resolveConfigured($config) : OwnerContext::resolve();

            OwnerContext::assertResolvedOrExplicitGlobal(
                $owner,
                sprintf('%s requires an owner context or explicit global context.', $modelClass),
            );
        }

        if (is_string($owner)) {
            throw new InvalidArgumentException('Owner must be an Eloquent model, null, or omitted.');
        }

        if ($config !== null) {
            $query = OwnerQuery::applyToEloquentBuilder(
                $query->withoutGlobalScope(OwnerScope::class),
                $owner,
                $includeGlobal,
                $config->ownerTypeColumn,
                $config->ownerIdColumn,
            );
        } elseif (method_exists($modelClass, 'scopeForOwner')) {
            $query = OwnerQuery::applyToEloquentBuilder(
                $query->withoutGlobalScope(OwnerScope::class),
                $owner,
                $includeGlobal,
            );
        } else {
            throw new InvalidArgumentException(sprintf(
                '%s does not implement owner scoping. Use the HasOwner trait before using OwnerWriteGuard.',
                $modelClass,
            ));
        }

        return $query;
    }
}
