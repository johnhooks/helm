<?php

declare(strict_types=1);

namespace Helm\Navigation;

use DateTimeImmutable;
use Helm\Database\Schema;
use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\Navigation\Contracts\UserNodeRepository;
use RuntimeException;

final class WpdbUserNodeRepository implements UserNodeRepository
{
    public function __construct(private readonly GameClock $gameClock)
    {
    }

    public function upsert(int $userId, int $nodeId, ?DateTimeImmutable $at = null): bool
    {
        global $wpdb;
        $inserted = $wpdb->query($wpdb->prepare(
            'INSERT INTO %i (user_id, node_id, discovered_at)
             SELECT %d, n.id, %s FROM %i n WHERE n.id = %d AND n.visibility = %d
             ON DUPLICATE KEY UPDATE node_id = n.id',
            Schema::table(Schema::TABLE_USER_NODE),
            $userId,
            Date::toString($at ?? $this->gameClock->now()),
            Schema::table(Schema::TABLE_NAV_NODES),
            $nodeId,
            NodeVisibility::Hidden->value
        ));
        if ($inserted === false) {
            throw new RuntimeException("Could not record node {$nodeId} for pilot {$userId}: " . $wpdb->last_error);
        }
        return $inserted === 1;
    }

    public function get(int $userId, int $nodeId): ?UserNode
    {
        return $this->getMany($userId, [$nodeId])[$nodeId] ?? null;
    }

    public function getMany(int $userId, array $ids): array
    {
        global $wpdb;
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $query = $this->visible($userId) . $wpdb->prepare(" AND n.id IN ($placeholders)", ...array_values($ids));
        return $this->read($query);
    }

    public function paginate(
        int $userId,
        ?NodeType $type = null,
        int $page = 1,
        int $perPage = 100,
        ?NodeVisibility $visibility = null,
    ): array {
        global $wpdb;
        $query = $this->visible($userId);
        if ($type !== null) {
            $query .= $wpdb->prepare(' AND n.type = %d', $type->value);
        }
        if ($visibility !== null) {
            $query .= $wpdb->prepare(' AND n.visibility = %d', $visibility->value);
        }
        $total = $wpdb->get_var("SELECT COUNT(*) {$query}");
        if ($total === null) {
            throw new RuntimeException("Could not count visible nodes for pilot {$userId}: " . $wpdb->last_error);
        }
        $query .= $wpdb->prepare(' ORDER BY n.id LIMIT %d OFFSET %d', $perPage, ($page - 1) * $perPage);
        return ['nodes' => array_values($this->read($query)), 'total' => (int) $total];
    }

    private function visible(int $userId): string
    {
        global $wpdb;
        return $wpdb->prepare(
            'FROM %i n LEFT JOIN %i u ON u.node_id = n.id AND u.user_id = %d
             WHERE (n.visibility = %d OR u.node_id IS NOT NULL)',
            Schema::table(Schema::TABLE_NAV_NODES),
            Schema::table(Schema::TABLE_USER_NODE),
            $userId,
            NodeVisibility::Public->value
        );
    }

    /** @return array<int, UserNode> */
    private function read(string $query): array
    {
        global $wpdb;
        $rows = $wpdb->get_results("SELECT n.*, u.discovered_at {$query}", ARRAY_A);
        if ($rows === null || $wpdb->last_error !== '') {
            throw new RuntimeException('Could not read visible nodes: ' . $wpdb->last_error);
        }
        $result = [];
        foreach ($rows as $row) {
            $node = Node::fromRow($row);
            $result[$node->id] = new UserNode($node, $row['discovered_at']);
        }
        return $result;
    }
}
