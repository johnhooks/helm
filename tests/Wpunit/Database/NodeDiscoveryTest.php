<?php

declare(strict_types=1);

namespace Tests\Wpunit\Database;

use Helm\Database\Provider;
use Helm\Database\Schema;
use Helm\Lib\Date;
use Helm\Navigation\Contracts\EdgeRepository;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\Contracts\UserEdgeRepository;
use Helm\Navigation\Contracts\UserNodeRepository;
use Helm\Navigation\NodeType;
use Helm\Navigation\NodeVisibility;
use Helm\ShipLink\ActionFactory;
use Helm\ShipLink\ActionResolver;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Contracts\ShipStateRepository;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;

/** @property WpunitTester $tester */
final class NodeDiscoveryTest extends WPTestCase
{
    public function tear_down(): void
    {
        Date::setTestNow();
        parent::tear_down();
    }

    public function test_reloading_a_fresh_origin_preserves_pilot_discoveries_and_active_travel(): void
    {
        helm(Provider::class)->maybeUpgradeSchema();
        $this->tester->haveOrigin();
        $mira = self::factory()->user->create();
        $elias = self::factory()->user->create();
        $observer = self::factory()->user->create();
        $nodes = helm(NodeRepository::class);
        $edges = helm(EdgeRepository::class);
        $known = helm(UserNodeRepository::class);
        $routes = helm(UserEdgeRepository::class);
        $this->assertSame(0, $known->paginate($mira, visibility: NodeVisibility::Hidden)['total']);
        $sol = $nodes->create(0, 0, 0, NodeType::System);
        $w = $nodes->create(1, 0, 0);
        $end = $nodes->create(2, 0, 0);
        $parked = $nodes->create(3, 0, 0);
        $nodes->create(4, 0, 0);
        $a = $edges->create($sol->id, $w->id, 1);
        $b = $edges->create($w->id, $end->id, 1);
        Date::setTestNow('2026-01-01 00:00:00');
        $routes->upsert($mira, $a->id);
        Date::advanceTestNow(60);
        $routes->upsert($mira, $b->id);
        $routes->upsert($elias, $a->id);
        $known->upsert($elias, $parked->id);
        $this->tester->haveShip(['node_id' => $parked->id, 'ownerId' => $elias]);
        $ship = $this->tester->haveShip(['node_id' => $sol->id, 'ownerId' => $mira, 'core_life' => 1000]);
        $jump = helm(ActionFactory::class)->create($ship->postId(), ActionType::Jump, [
            'from_node_id' => $sol->id,
            'target_node_id' => $end->id,
            'route' => [$a->id, $b->id],
        ]);

        Date::advanceTestNow(60);
        helm(Provider::class)->maybeUpgradeSchema();
        wp_cache_flush();
        $this->assertFalse(Schema::needsUpgrade());
        $this->assertNotNull($known->get($observer, $sol->id));
        $this->assertSame(0, $known->paginate($observer, visibility: NodeVisibility::Hidden)['total']);
        $this->assertSame(2, $known->paginate($mira, visibility: NodeVisibility::Hidden)['total']);
        $this->assertSame(2, $known->paginate($elias, visibility: NodeVisibility::Hidden)['total']);
        $this->assertSame('2026-01-01 00:00:00', $known->get($mira, $w->id)->discoveredAt);
        $this->assertSame('2026-01-01 00:01:00', $known->get($mira, $end->id)->discoveredAt);
        $this->assertSame('2026-01-01 00:01:00', $known->get($elias, $w->id)->discoveredAt);
        $this->assertSame('2026-01-01 00:01:00', $known->get($elias, $parked->id)->discoveredAt);
        $this->assertNull($known->get($elias, $end->id));
        $this->assertNull($known->get($mira, $parked->id));

        Date::advanceTestNow(60);
        helm(Provider::class)->maybeUpgradeSchema();
        $this->assertSame('2026-01-01 00:01:00', $known->get($elias, $parked->id)->discoveredAt);
        $this->assertSame(2, $known->paginate($elias, visibility: NodeVisibility::Hidden)['total']);
        foreach ([$w->id, $end->id] as $arrival) {
            Date::setTestNow($jump->deferred_until);
            $this->assertTrue(helm(ActionRepository::class)->claim($jump->id));
            $jump = helm(ActionResolver::class)->resolve($jump->id);
            $this->assertSame($arrival, helm(ShipStateRepository::class)->find($ship->postId())->node_id);
        }
        $this->assertSame(ActionStatus::Fulfilled, $jump->status);
    }
}
