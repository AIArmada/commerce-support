<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support\Payment;

use Illuminate\Database\Connection;

final class PaymentTimestampColumns
{
    /** @var array<string, list<string>> */
    private array $columns = [];

    public function has(Connection $connection, string $table, string $column): bool
    {
        $key = hash('sha256', serialize([
            spl_object_id($connection),
            $connection->getName(),
            $connection->getDatabaseName(),
            $connection->getTablePrefix(),
            $table,
        ]));

        $this->columns[$key] ??= $connection->getSchemaBuilder()->getColumnListing($table);

        return in_array($column, $this->columns[$key], true);
    }
}
