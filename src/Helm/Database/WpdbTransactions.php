<?php

declare(strict_types=1);

namespace Helm\Database;

use Helm\Database\Contracts\Transactions;

/** Preserve the existing SQL transaction/savepoint behavior for production actions. */
final class WpdbTransactions implements Transactions
{
    public function begin(): void
    {
        Transaction::begin();
    }

    public function commit(): void
    {
        Transaction::commit();
    }

    public function rollback(): void
    {
        Transaction::rollback();
    }

    public function run(callable $callback): mixed
    {
        return Transaction::run($callback);
    }
}
