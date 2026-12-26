<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Filament\Assets\Concerns;

use Filament\Support\Assets\Asset;

/**
 * @phpstan-require-extends Asset
 */
trait ResolvesContentHashVersion
{
    public function getVersion(): string
    {
        $path = $this->getPath();

        if ($this->isRemote() || ! is_string($path) || $path === '' || ! is_file($path)) {
            return parent::getVersion();
        }

        $hash = @hash_file('sha256', $path);

        return is_string($hash) ? $hash : parent::getVersion();
    }
}
