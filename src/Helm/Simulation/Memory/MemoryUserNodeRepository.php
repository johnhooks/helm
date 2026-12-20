<?php

declare(strict_types=1);

namespace Helm\Simulation\Memory;

use DateTimeImmutable;
use Helm\Lib\Date;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\Contracts\UserNodeRepository;
use Helm\Navigation\Node;
use Helm\Navigation\NodeType;
use Helm\Navigation\NodeVisibility;
use Helm\Navigation\UserNode;

final class MemoryUserNodeRepository implements UserNodeRepository, TransactionalStore
{
    use RestoresTransactionState;

    /** @var array<int, array<int, string>> */
    private array $discoveries = [];

    public function __construct(private readonly NodeRepository $nodes)
    {
    }

    protected function transactionState(): array
    {
        return ['discoveries' => $this->discoveries];
    }

    protected function restoreTransactionState(array $state): void
    {
        $this->discoveries = $state['discoveries'];
    }

    public function upsert(int $userId, int $nodeId, ?DateTimeImmutable $at = null): bool
    {
        if (
            isset($this->discoveries[$userId][$nodeId])
            || $this->nodes->get($nodeId)?->visibility !== NodeVisibility::Hidden
        ) {
            return false;
        }
        $this->discoveries[$userId][$nodeId] = Date::toString($at ?? Date::now());
        return true;
    }

    public function get(int $userId, int $nodeId): ?UserNode
    {
        return $this->getMany($userId, [$nodeId])[$nodeId] ?? null;
    }

    public function getMany(int $userId, array $ids): array
    {
        return $this->visible($userId, $this->nodes->getMany($ids));
    }

    public function paginate(
        int $userId,
        ?NodeType $type = null,
        int $page = 1,
        int $perPage = 100,
        ?NodeVisibility $visibility = null,
    ): array {
        $nodes = $this->nodes->paginate($type, 1, PHP_INT_MAX)['nodes'];
        $visible = $this->visible($userId, $nodes);
        if ($visibility !== null) {
            $visible = array_filter($visible, static fn (UserNode $entry): bool => $entry->node->visibility === $visibility);
        }
        return ['nodes' => array_slice($visible, ($page - 1) * $perPage, $perPage), 'total' => count($visible)];
    }

    /**
     * @param Node[] $nodes
     * @return array<int, UserNode>
     */
    private function visible(int $userId, array $nodes): array
    {
        $result = [];
        foreach ($nodes as $node) {
            $at = $this->discoveries[$userId][$node->id] ?? null;
            if ($node->visibility === NodeVisibility::Public || $at !== null) {
                $result[$node->id] = new UserNode($node, $at);
            }
        }
        return $result;
    }
}
