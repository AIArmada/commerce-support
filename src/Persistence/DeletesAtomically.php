<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Persistence;

use Throwable;

trait DeletesAtomically
{
    public function delete(): ?bool
    {
        $connection = $this->getConnection();
        $initialLevel = $connection->transactionLevel();
        $wasExisting = $this->exists;
        $originalKey = $this->getRawOriginal($this->getKeyName()) ?? $this->getKey();

        try {
            $connection->beginTransaction();
            $deleted = $this->prepareAtomicDelete() ? parent::delete() : false;

            if ($deleted === false) {
                if ($connection->transactionLevel() > $initialLevel) {
                    $connection->rollBack($initialLevel);
                    $this->exists = $wasExisting;
                }

                return false;
            }

            $connection->commit();

            return $deleted;
        } catch (Throwable $exception) {
            if ($connection->transactionLevel() > $initialLevel) {
                $connection->rollBack($initialLevel);
                $this->exists = $wasExisting;
            } elseif ($wasExisting && ! $this->exists && (is_string($originalKey) || is_int($originalKey))) {
                try {
                    $this->exists = $this->newModelQuery()->whereKey($originalKey)->getQuery()->useWritePdo()->exists();
                } catch (Throwable) {
                }
            }

            throw $exception;
        }
    }

    protected function prepareAtomicDelete(): bool
    {
        return true;
    }
}
