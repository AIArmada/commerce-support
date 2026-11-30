<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;
use LogicException;
use Throwable;

final class CrossConnectionTransaction
{
    /**
     * Run the child write while a lock transaction on the lock connection is open.
     *
     * On separate connections the child transaction commits before the lock
     * transaction releases, and the child after-commit callbacks are flushed
     * only after that release. The caller must not already be inside a
     * transaction on either connection.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $work
     * @return TReturn
     */
    public function run(
        ConnectionInterface $lockConnection,
        ConnectionInterface $childConnection,
        Closure $work,
    ): mixed {
        if (! $lockConnection instanceof Connection || ! $childConnection instanceof Connection) {
            throw new LogicException('Cross-connection transactions require concrete database connections.');
        }

        if ($lockConnection->getName() === $childConnection->getName()) {
            return $lockConnection->transaction($work);
        }

        if ($lockConnection->transactionLevel() !== 0 || $childConnection->transactionLevel() !== 0) {
            throw new LogicException(sprintf(
                'Cross-connection transaction [%s] -> [%s] must start outside an existing transaction on either connection.',
                $lockConnection->getName(),
                $childConnection->getName(),
            ));
        }

        $transactionManager = app('db.transactions');
        $deferredManager = new DeferredDatabaseTransactionsManager;
        $childConnection->setTransactionManager($deferredManager);

        $result = [];
        $childCommitted = false;
        $failure = null;

        try {
            $lockConnection->beginTransaction();

            try {
                $childConnection->beginTransaction();
                $result = [$work()];
                $childConnection->commit();
                $childCommitted = true;
                $lockConnection->commit();
            } catch (Throwable $exception) {
                $failure = $exception;

                if ($childConnection->transactionLevel() > 0) {
                    $childConnection->rollBack(0);
                }

                if ($lockConnection->transactionLevel() > 0) {
                    $lockConnection->rollBack(0);
                }
            }
        } finally {
            $childConnection->setTransactionManager($transactionManager);
        }

        if ($failure !== null && ! $childCommitted) {
            try {
                $deferredManager->flushRollbackCallbacks();
            } finally {
                throw $failure;
            }
        }

        $deferredManager->flushCommittedCallbacks();

        if ($failure !== null) {
            throw $failure;
        }

        if ($result === []) {
            throw new LogicException('Transaction completed without a result.');
        }

        return $result[0];
    }
}
