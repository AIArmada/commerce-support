<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\UserPreferences\Models;

use Eloquent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_type
 * @property string $user_id
 * @property string|null $searchable_type
 * @property string|null $searchable_id
 * @property string $name
 * @property array<array-key, mixed>|null $query
 * @property array<array-key, mixed>|null $filters
 * @property array<array-key, mixed>|null $meta
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Model|Eloquent $user
 * @property-read Model|Eloquent|null $searchable
 */
class SavedSearch extends Model
{
    use HasFactory;
    use HasUuids;

    /**
     * Polymorphic identities (user/searchable) are set server-side via the
     * owning relationship; only search content is mass-assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'query', 'filters',
        'meta',
    ];

    public function getTable(): string
    {
        return config('commerce-support.database.tables.saved_searches', 'saved_searches');
    }

    protected function casts(): array
    {
        return [
            'query' => 'array',
            'filters' => 'array',
            'meta' => 'array',
        ];
    }

    public function user(): MorphTo
    {
        return $this->morphTo();
    }

    public function searchable(): MorphTo
    {
        return $this->morphTo();
    }
}
