<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\SlugRedirects\Support;

use AIArmada\CommerceSupport\Features\SlugRedirects\Models\SlugRedirect;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

final readonly class SlugRedirectGraph
{
    public function lock(ConnectionInterface $connection): void
    {
        $connection->selectOne('select pg_advisory_xact_lock(hashtext(?))', ['commerce-support:slug-redirects:' . (new SlugRedirect)->getTable()]);
    }

    public function assertTarget(Model $target): void
    {
        if (! $target->exists || ! Str::isUuid((string) $target->getKey()) || $target->getConnection() !== (new SlugRedirect)->getConnection()) {
            throw new InvalidArgumentException('A persisted redirectable model on the redirect connection is required.');
        }

        $target->newQuery()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();
    }

    public function assertSlug(string $slug): void
    {
        if ($slug === '' || $slug !== mb_trim($slug) || mb_strlen($slug) > 255) {
            throw new InvalidArgumentException('Invalid redirect slug.');
        }
    }

    public function assertPath(string $path): void
    {
        $decoded = rawurldecode($path);

        if (mb_strlen($path) > 2048 || ! str_starts_with($path, '/') || ! str_starts_with($decoded, '/') || str_starts_with($decoded, '//')
            || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $decoded) !== 0
            || preg_match('/[\x00-\x20\x7f\\\\?#]/', $decoded) !== 0) {
            throw new InvalidArgumentException('A canonical local redirect path is required.');
        }
    }

    public function assertDestination(Model $target, string $source, string $destination): void
    {
        $this->assertPath($source);
        $this->assertPath($destination);

        if ($source === $destination || SlugRedirect::query()->where('source_path', $destination)->exists()) {
            throw new InvalidArgumentException('A redirect must point to a terminal canonical path.');
        }

        $existing = SlugRedirect::query()->where('source_path', $source)->first();

        if ($existing !== null && ($existing->redirectable_type !== $target->getMorphClass() || $existing->redirectable_id !== (string) $target->getKey())) {
            throw new InvalidArgumentException('The source path belongs to another redirectable record.');
        }
    }
}
