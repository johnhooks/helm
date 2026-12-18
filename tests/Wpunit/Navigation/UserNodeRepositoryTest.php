<?php

declare(strict_types=1);

namespace Tests\Wpunit\Navigation;

use Helm\Database\Contracts\Transactions;
use Helm\Database\Schema;
use Helm\Lib\Date;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\Contracts\UserNodeRepository;
use Helm\Navigation\NodeType;
use Helm\Navigation\NodeVisibility;
use Helm\Simulation\Memory\MemoryNodeRepository;
use Helm\Simulation\Memory\MemoryTransactions;
use Helm\Simulation\Memory\MemoryUserNodeRepository;
use lucatume\WPBrowser\TestCase\WPTestCase;
use RuntimeException;

final class UserNodeRepositoryTest extends WPTestCase
{
    public function test_wordpress_discoveries(): void
    {
        $this->checkKnowledge(helm(NodeRepository::class), helm(UserNodeRepository::class), helm(Transactions::class));
    }

    public function test_database_failure_is_not_a_repeat_discovery(): void
    {
        global $wpdb;
        $node = helm(NodeRepository::class)->create(2, 0, 0);
        $known = helm(UserNodeRepository::class);
        $table = Schema::table(Schema::TABLE_USER_NODE);
        $fail = static fn (string $sql): string => str_replace($table, $table . '_missing', $sql);
        $previous = $wpdb->suppress_errors();
        add_filter('query', $fail);
        try {
            $known->upsert(7, $node->id);
            $this->fail('Expected discovery to fail.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString("node {$node->id} for pilot 7", $error->getMessage());
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($previous);
        }
        $this->assertNull($known->get(7, $node->id));
    }

    public function test_simulation_discoveries_and_reset(): void
    {
        $nodes = new MemoryNodeRepository();
        $known = new MemoryUserNodeRepository($nodes);
        $this->checkKnowledge($nodes, $known, new MemoryTransactions([$nodes, $known]));
        $this->assertSame(0, (new MemoryUserNodeRepository($nodes))->paginate(7, visibility: NodeVisibility::Hidden)['total']);
    }

    private function checkKnowledge(NodeRepository $nodes, UserNodeRepository $known, Transactions $tx): void
    {
        $public = $nodes->create(1, 0, 0, NodeType::System);
        $waypoint = $nodes->create(2, 0, 0, hash: 'shared-waypoint');
        $hidden = $nodes->create(3, 0, 0, NodeType::System, visibility: NodeVisibility::Hidden);
        $this->assertSame(NodeVisibility::Public, $public->visibility);
        $this->assertSame(NodeVisibility::Hidden, $waypoint->visibility);
        $this->assertSame($waypoint->id, $nodes->create(2, 0, 0, hash: 'shared-waypoint')->id);
        $this->assertFalse($known->upsert(7, $public->id));
        $this->assertNull($known->get(7, $public->id)->discoveredAt);
        $this->assertNull($known->get(7, $hidden->id));
        $this->assertSame([$public->id], array_keys($known->getMany(7, [$public->id, $hidden->id, $waypoint->id])));

        $at = '2032-01-04 10:04:00';
        $this->assertTrue(Date::withTestNow($at, fn () => $known->upsert(7, $waypoint->id)));
        $this->assertFalse($known->upsert(7, $waypoint->id));
        $this->assertSame($at, $known->get(7, $waypoint->id)->discoveredAt);
        $this->assertNull($known->get(8, $waypoint->id));
        $this->assertTrue($known->upsert(8, $waypoint->id));
        $this->assertNotSame($at, $known->get(8, $waypoint->id)->discoveredAt);
        $this->assertEquals($waypoint, $known->get(8, $waypoint->id)->node);

        $tx->begin();
        try {
            $this->assertTrue($known->upsert(7, $hidden->id));
            $page = $known->paginate(7, page: 2, perPage: 1, visibility: NodeVisibility::Hidden);
            $this->assertSame(2, $page['total']);
            $this->assertSame($hidden->id, $page['nodes'][0]->node->id);
            $this->assertSame(1, $known->paginate(7, NodeType::Waypoint)['total']);
            $this->assertNull($known->get(8, $hidden->id));
        } finally {
            $tx->rollback();
        }
        $this->assertNull($known->get(7, $hidden->id));
        $this->assertSame(1, $known->paginate(7, visibility: NodeVisibility::Hidden)['total']);
    }
}
