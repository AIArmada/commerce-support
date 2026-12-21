<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Persistence;

use AIArmada\CommerceSupport\Contracts\OwnerScopeIdentifiable;
use AIArmada\CommerceSupport\Support\OwnerScopeKey;
use BadMethodCallException;
use Carbon\CarbonImmutable;
use DateInterval;
use DateTimeInterface;
use Illuminate\Cache\Repository;
use Illuminate\Cache\TaggableStore;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use stdClass;
use Throwable;

/**
 * Owner-scoped cache key builder and accessor.
 *
 * Enforces `owner:{ownerScopeKey}:{logicalKey}` pattern to prevent cache bleed
 * across tenants in a shared-cache, single-database multitenancy model.
 *
 * @example
 * ```php
 * // Build an owner-scoped cache key
 * $key = OwnerCache::key($owner, 'user.preferences');
 * // Result: "owner:sha256hash:v<version>:user.preferences"
 *
 * // Get/put with owner scoping
 * $prefs = OwnerCache::get($owner, 'user.preferences');
 *
 * OwnerCache::put($owner, 'user.preferences', $preferences, CarbonImmutable::now()->addHour());
 *
 * // Forget owner-scoped key
 * OwnerCache::forget($owner, 'user.preferences');
 *
 * // Forget all keys for an owner (by prefix)
 * OwnerCache::forgetOwner($owner);
 * ```
 */
final class OwnerCache
{
    /** @var array{__aiarmada_owner_cache_null__: true} */
    private const array NULL_SENTINEL = ['__aiarmada_owner_cache_null__' => true];

    /**
     * Build an owner-scoped cache key.
     *
     * Keys embed the owner's current cache version, so forgetOwner()
     * invalidates every key on every driver — including drivers without tag
     * support — by bumping the version.
     *
     * @param  Model|OwnerScopeIdentifiable|null  $owner  The owner model or scope-identifiable object (null = global context)
     * @param  string  $logicalKey  The application logical key (e.g., 'cart.summary')
     * @return string The full scoped cache key (e.g., 'owner:sha256hash:v<version>:cart.summary')
     *
     * @throws InvalidArgumentException if logicalKey is empty or contains invalid characters
     */
    public static function key(Model | OwnerScopeIdentifiable | null $owner, string $logicalKey): string
    {
        return self::keyForOwnerKey(OwnerScopeKey::forOwner($owner), $logicalKey);
    }

    /**
     * Current cache version for the owner. Bumped by forgetOwner().
     */
    public static function version(Model | OwnerScopeIdentifiable | null $owner): string
    {
        return self::versionForOwnerKey(OwnerScopeKey::forOwner($owner));
    }

    /**
     * Retrieve a value from the owner-scoped cache.
     *
     * @template T
     *
     * @param  T|null  $default
     * @return T|null
     */
    public static function get(Model | OwnerScopeIdentifiable | null $owner, string $logicalKey, mixed $default = null): mixed
    {
        $ownerKey = OwnerScopeKey::forOwner($owner);

        return self::unwrap(
            self::repositoryForOwnerKey($ownerKey)->get(
                self::keyForOwnerKey($ownerKey, $logicalKey),
                $default
            )
        );
    }

    /**
     * Store a value in the owner-scoped cache.
     */
    public static function put(Model | OwnerScopeIdentifiable | null $owner, string $logicalKey, mixed $value, DateTimeInterface | DateInterval | int | null $ttl = null): void
    {
        $ownerKey = OwnerScopeKey::forOwner($owner);

        self::repositoryForOwnerKey($ownerKey)->put(
            self::keyForOwnerKey($ownerKey, $logicalKey),
            self::wrap($value),
            $ttl
        );
    }

    /**
     * Retrieve a value from the cache or store a default.
     *
     * Rebuilds are guarded by an atomic lock so concurrent misses on an
     * expensive callback produce one rebuild instead of a thundering herd.
     * A legitimately cached `null` is returned as-is; drivers without lock
     * support degrade to an unguarded rebuild.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function remember(Model | OwnerScopeIdentifiable | null $owner, string $logicalKey, DateTimeInterface | DateInterval | int | null $ttl, callable $callback): mixed
    {
        $ownerKey = OwnerScopeKey::forOwner($owner);
        $repository = self::repositoryForOwnerKey($ownerKey);
        $key = self::keyForOwnerKey($ownerKey, $logicalKey);

        $missed = self::missedSentinel();

        $cached = $repository->get($key, $missed);

        if ($cached !== $missed) {
            return self::unwrap($cached);
        }

        if (self::supportsLocks($repository) === false) {
            return self::rememberWithoutLock($repository, $key, $ttl, $callback);
        }

        try {
            $lock = $repository->lock($key . ':lock', 10);
        } catch (BadMethodCallException) {
            return self::rememberWithoutLock($repository, $key, $ttl, $callback);
        }

        try {
            $lock->block(5);
        } catch (LockTimeoutException) {
            return $callback();
        }

        try {
            $missed = self::missedSentinel();
            $cached = $repository->get($key, $missed);

            if ($cached !== $missed) {
                return self::unwrap($cached);
            }

            $value = $callback();

            $repository->put($key, self::wrap($value), $ttl);

            return $value;
        } finally {
            $lock->release();
        }
    }

    public static function rememberQueryCount(Model | OwnerScopeIdentifiable | null $owner, string $logicalKey, int $ttl, Builder $query): int
    {
        return self::rememberQuery($owner, $logicalKey, $ttl, $query, fn (): int => $query->count());
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function rememberQuery(Model | OwnerScopeIdentifiable | null $owner, string $logicalKey, int $ttl, Builder $query, callable $callback): mixed
    {
        $connection = $query->getConnection();

        if ($connection instanceof Connection && $connection->transactionLevel() === 0) {
            $fingerprint = hash('sha256', serialize([
                $connection->getName(),
                $connection->getDatabaseName(),
                $connection->getTablePrefix(),
                $query->toSql(),
                $query->getBindings(),
            ]));

            return self::remember($owner, $logicalKey . '.' . $fingerprint, $ttl, $callback);
        }

        return $callback();
    }

    /**
     * Forget an owner-scoped cache key.
     */
    public static function forget(Model | OwnerScopeIdentifiable | null $owner, string $logicalKey): bool
    {
        $ownerKey = OwnerScopeKey::forOwner($owner);

        return self::repositoryForOwnerKey($ownerKey)->forget(self::keyForOwnerKey($ownerKey, $logicalKey));
    }

    /**
     * Forget all cache keys for an owner.
     *
     * Invalidation is portable: the owner's cache version is bumped so every
     * versioned key stops resolving on any driver. Tag flush is kept as a
     * best-effort memory release on drivers that support tagging.
     */
    public static function forgetOwner(Model | OwnerScopeIdentifiable | null $owner): void
    {
        $ownerKey = OwnerScopeKey::forOwner($owner);

        if (self::supportsTagging()) {
            try {
                Cache::tags([self::tag($ownerKey)])->flush();
            } catch (Throwable) {
                // Driver doesn't support tagging; the version bump below still invalidates.
            }
        }

        (new CacheVersionStore)->bump(self::versionKey($ownerKey));
    }

    private static function keyForOwnerKey(string $ownerKey, string $logicalKey): string
    {
        if ($logicalKey === '') {
            throw new InvalidArgumentException('Logical cache key cannot be empty.');
        }

        if (str_contains($logicalKey, ':')) {
            throw new InvalidArgumentException('Logical cache key cannot contain colons. Use dots or dashes instead.');
        }

        return 'owner:' . $ownerKey . ':v' . self::versionForOwnerKey($ownerKey) . ':' . $logicalKey;
    }

    private static function versionForOwnerKey(string $ownerKey): string
    {
        return (new CacheVersionStore)->version(self::versionKey($ownerKey));
    }

    private static function repositoryForOwnerKey(string $ownerKey): mixed
    {
        if (self::supportsTagging() === false) {
            return Cache::store();
        }

        try {
            return Cache::tags([self::tag($ownerKey)]);
        } catch (Throwable) {
            return Cache::store();
        }
    }

    private static function supportsTagging(): bool
    {
        try {
            return Cache::store()->getStore() instanceof TaggableStore;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Unique in-process sentinel used to detect a cache miss.
     */
    private static function missedSentinel(): stdClass
    {
        return new stdClass;
    }

    private static function wrap(mixed $value): mixed
    {
        return $value === null ? self::NULL_SENTINEL : $value;
    }

    private static function unwrap(mixed $value): mixed
    {
        return $value === self::NULL_SENTINEL ? null : $value;
    }

    private static function supportsLocks(mixed $repository): bool
    {
        try {
            $store = $repository->getStore();
        } catch (Throwable) {
            return false;
        }

        while ($store instanceof Repository) {
            $store = $store->getStore();
        }

        return $store instanceof LockProvider;
    }

    private static function rememberWithoutLock(mixed $repository, string $key, DateTimeInterface | DateInterval | int | null $ttl, callable $callback): mixed
    {
        $value = $callback();

        $repository->put($key, self::wrap($value), $ttl);

        return $value;
    }

    private static function tag(string $ownerKey): string
    {
        return "owner:{$ownerKey}";
    }

    private static function versionKey(string $ownerKey): string
    {
        return "owner:{$ownerKey}:__version";
    }
}
