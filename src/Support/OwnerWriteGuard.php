<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use AIArmada\CommerceSupport\Actions\ResolveOwnedModelOrFailAction;
use Illuminate\Database\Eloquent\Model;

final class OwnerWriteGuard
{
    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @return TModel
     */
    public static function findOrFailForOwner(
        string $modelClass,
        int | string $id,
        Model | string | null $owner = OwnerContext::CURRENT,
        bool $includeGlobal = false,
        ?string $message = null,
        bool $lockForUpdate = false,
    ): Model {
        /** @var TModel $model */
        $model = ResolveOwnedModelOrFailAction::run(
            modelClass: $modelClass,
            id: $id,
            owner: $owner,
            includeGlobal: $includeGlobal,
            message: $message,
            lockForUpdate: $lockForUpdate,
        );

        return $model;
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  list<string>  $ids
     */
    public static function lockAllForOwner(string $modelClass, array $ids): void
    {
        app(ResolveOwnedModelOrFailAction::class)->lockAll($modelClass, $ids);
    }
}
