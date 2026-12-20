<?php

declare(strict_types=1);

namespace Helm\Navigation\Contracts;

use DateTimeImmutable;
use Helm\Navigation\NodeType;
use Helm\Navigation\NodeVisibility;
use Helm\Navigation\UserNode;

interface UserNodeRepository
{
    /** True only for the first discovery of a hidden location by this pilot. */
    public function upsert(int $userId, int $nodeId, ?DateTimeImmutable $at = null): bool;

    public function get(int $userId, int $nodeId): ?UserNode;

    /**
     * @param int[] $ids
     * @return array<int, UserNode> Visible nodes keyed by node ID.
     */
    public function getMany(int $userId, array $ids): array;

    /** @return array{nodes: list<UserNode>, total: int} Visible nodes in node ID order. */
    public function paginate(
        int $userId,
        ?NodeType $type = null,
        int $page = 1,
        int $perPage = 100,
        ?NodeVisibility $visibility = null,
    ): array;
}
