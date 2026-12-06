<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\SlugRedirects\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property string $id
 * @property string $redirectable_type
 * @property string $redirectable_id
 * @property string $source_slug
 * @property string $source_path
 * @property string $destination_slug
 * @property string $destination_path
 * @property CarbonImmutable|null $first_visited_at
 * @property CarbonImmutable|null $last_redirected_at
 * @property int $redirect_count
 */
class SlugRedirect extends Model
{
    use HasUuids;

    protected $fillable = [
        'source_slug', 'source_path', 'destination_slug', 'destination_path',
    ];

    public function getTable(): string
    {
        return config('commerce-support.database.tables.slug_redirects', 'slug_redirects');
    }

    protected function casts(): array
    {
        return [
            'first_visited_at' => 'immutable_datetime',
            'last_redirected_at' => 'immutable_datetime',
            'redirect_count' => 'integer',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function redirectable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForRedirectable(Builder $query, Model $model): Builder
    {
        return $query->whereMorphedTo('redirectable', $model);
    }
}
