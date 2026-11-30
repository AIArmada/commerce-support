<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use Illuminate\Database\DatabaseTransactionRecord;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Support\Collection;

final class DeferredDatabaseTransactionsManager extends DatabaseTransactionsManager
{
    /** @var Collection<int, DatabaseTransactionRecord> */
    private Collection $deferredCommitCallbacks;

    /** @var Collection<int, DatabaseTransactionRecord> */
    private Collection $deferredRollbackCallbacks;

    public function __construct()
    {
        parent::__construct();

        $this->deferredCommitCallbacks = new Collection;
        $this->deferredRollbackCallbacks = new Collection;
    }

    /**
     * @return array<int, DatabaseTransactionRecord>
     */
    public function commit($connection, $levelBeingCommitted, $newTransactionLevel): array
    {
        if ($newTransactionLevel !== 0) {
            parent::commit($connection, $levelBeingCommitted, $newTransactionLevel);

            return [];
        }

        $this->stageTransactions($connection, $levelBeingCommitted);

        if (isset($this->currentTransaction[$connection])) {
            $this->currentTransaction[$connection] = $this->currentTransaction[$connection]->parent;
        }

        $this->pendingTransactions = $this->pendingTransactions->reject(
            fn (DatabaseTransactionRecord $transaction): bool => $transaction->connection === $connection
                && $transaction->level >= $levelBeingCommitted
        )->values();

        $partitions = $this->committedTransactions->partition(
            fn (DatabaseTransactionRecord $transaction): bool => $transaction->connection === $connection
        );

        $forThisConnection = $partitions->get(0, new Collection);
        $forOtherConnections = $partitions->get(1, new Collection);

        $this->committedTransactions = $forOtherConnections->values();
        $this->deferredCommitCallbacks = $this->deferredCommitCallbacks->merge($forThisConnection)->values();

        return $forThisConnection->all();
    }

    public function rollback($connection, $newTransactionLevel)
    {
        if ($newTransactionLevel === 0) {
            $transactions = $this->committedTransactions->filter(
                fn (DatabaseTransactionRecord $transaction): bool => $transaction->connection === $connection
            );

            for ($transaction = $this->currentTransaction[$connection] ?? null; isset($transaction); $transaction = $transaction->parent) {
                $transactions->push($transaction);
            }

            $this->currentTransaction[$connection] = null;
            $this->pendingTransactions = $this->pendingTransactions->reject(
                fn (DatabaseTransactionRecord $transaction): bool => $transaction->connection === $connection
            )->values();

            $this->committedTransactions = $this->committedTransactions->reject(
                fn (DatabaseTransactionRecord $transaction): bool => $transaction->connection === $connection
            )->values();

            $this->deferredRollbackCallbacks = $this->deferredRollbackCallbacks
                ->merge($transactions->sortByDesc(fn (DatabaseTransactionRecord $transaction): int => $transaction->level))
                ->values();

            return;
        }

        $this->pendingTransactions = $this->pendingTransactions->reject(
            fn (DatabaseTransactionRecord $transaction): bool => $transaction->connection === $connection
                && $transaction->level > $newTransactionLevel
        )->values();

        if ($this->currentTransaction) {
            do {
                $this->removeCommittedTransactionsThatAreChildrenOf($this->currentTransaction[$connection]);
                $this->deferredRollbackCallbacks->push($this->currentTransaction[$connection]);
                $this->currentTransaction[$connection] = $this->currentTransaction[$connection]->parent;
            } while (
                isset($this->currentTransaction[$connection])
                && $this->currentTransaction[$connection]->level > $newTransactionLevel
            );
        }
    }

    public function flushCommittedCallbacks(): void
    {
        $transactions = $this->deferredCommitCallbacks;
        $this->deferredCommitCallbacks = new Collection;

        $transactions->each(fn (DatabaseTransactionRecord $transaction) => $transaction->executeCallbacks());
    }

    public function flushRollbackCallbacks(): void
    {
        $transactions = $this->deferredRollbackCallbacks->sortByDesc(
            fn (DatabaseTransactionRecord $transaction): int => $transaction->level
        );
        $this->deferredRollbackCallbacks = new Collection;

        $transactions->each(fn (DatabaseTransactionRecord $transaction) => $transaction->executeCallbacksForRollback());
    }

    protected function removeCommittedTransactionsThatAreChildrenOf(DatabaseTransactionRecord $transaction): void
    {
        $partitions = $this->committedTransactions->partition(
            fn (DatabaseTransactionRecord $committed): bool => $committed->connection === $transaction->connection
                && $committed->parent === $transaction
        );

        $removedTransactions = $partitions->get(0, new Collection);
        $this->committedTransactions = $partitions->get(1, new Collection);

        $removedTransactions->each(
            fn (DatabaseTransactionRecord $committed) => $this->removeCommittedTransactionsThatAreChildrenOf($committed)
        );

        $this->deferredRollbackCallbacks = $this->deferredRollbackCallbacks->merge($removedTransactions)->values();
    }
}
