<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseTransactionsManager;

final class ExternalCallBoundary
{
    public static function isOpen(ConnectionInterface $connection): bool
    {
        $level = $connection->transactionLevel();

        if ($level === 0) {
            return true;
        }

        $manager = app()->bound('db.transactions') ? app('db.transactions') : null;

        return $manager instanceof DatabaseTransactionsManager && $manager->afterCommitCallbacksShouldBeExecuted($level);
    }
}
