<?php

declare(strict_types=1);

namespace Helm\Database\Contracts;

/** Transaction boundary shared by persistent and memory-backed action lifecycles. */
interface Transactions
{
    public function begin(): void;
    public function commit(): void;
    public function rollback(): void;

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function run(callable $callback): mixed;
}
