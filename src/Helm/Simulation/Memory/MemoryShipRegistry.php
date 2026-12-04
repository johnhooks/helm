<?php

declare(strict_types=1);

namespace Helm\Simulation\Memory;

/** Identity allocation shared by player ships and generated derelicts in a simulation. */
final class MemoryShipRegistry implements TransactionalStore
{
    use RestoresTransactionState;

    /** @return array<string, mixed> */
    protected function transactionState(): array
    {
        return ['ships' => $this->ships, 'nextId' => $this->nextId];
    }

    /** @param array<string, mixed> $state */
    protected function restoreTransactionState(array $state): void
    {
        $this->ships = $state['ships'];
        $this->nextId = $state['nextId'];
    }


    private int $nextId = 1;

    /** @var array<int, MemoryShipIdentity> */
    private array $ships = [];

    public function create(string $name, int $ownerId): MemoryShipIdentity
    {
        $identity = new MemoryShipIdentity($this->nextId++, $name, $ownerId);
        $this->ships[$identity->postId()] = $identity;
        return $identity;
    }

    public function find(int $id): ?MemoryShipIdentity
    {
        return $this->ships[$id] ?? null;
    }
}
