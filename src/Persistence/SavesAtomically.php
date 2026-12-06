<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Persistence;

trait SavesAtomically
{
    /** @param array<string, mixed> $options */
    public function save(array $options = []): bool
    {
        return $this->getConnection()->transaction(function () use ($options): bool {
            $this->prepareAtomicSave();

            return parent::save($options);
        });
    }

    abstract protected function prepareAtomicSave(): void;
}
