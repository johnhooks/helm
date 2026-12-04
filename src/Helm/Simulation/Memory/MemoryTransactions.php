<?php

declare(strict_types=1);

namespace Helm\Simulation\Memory;

use Closure;
use Helm\Database\Contracts\Transactions;
use LogicException;
use Throwable;

/** Nested checkpoints provide the same rollback boundary as SQL savepoints. */
final class MemoryTransactions implements Transactions
{
    /** @var list<list<Closure>> */
    private array $stack = [];

    /** @param list<TransactionalStore> $stores */
    public function __construct(private readonly array $stores)
    {
    }

    public function begin(): void
    {
        $this->stack[] = array_map(static fn (TransactionalStore $store): Closure => $store->checkpoint(), $this->stores);
    }

    public function commit(): void
    {
        $this->pop();
    }

    public function rollback(): void
    {
        foreach (array_reverse($this->pop()) as $restore) {
            $restore();
        }
    }

    public function run(callable $callback): mixed
    {
        $this->begin();
        try {
            $result = $callback();
            $this->commit();
            return $result;
        } catch (Throwable $error) {
            $this->rollback();
            throw $error;
        }
    }

    /** @return list<Closure> */
    private function pop(): array
    {
        return array_pop($this->stack) ?? throw new LogicException('No active memory transaction.');
    }
}
