<?php

declare(strict_types=1);

namespace Tests\Wpunit\Abilities\Player;

use Helm\Lib\Date;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\Contracts\UserNodeRepository;
use Helm\Navigation\NodeType;
use Helm\Navigation\NodeVisibility;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;
use WP_REST_Request;

/**
 * @covers \Helm\Abilities\Player\ListKnownNodes
 * @property WpunitTester $tester
 */
class ListKnownNodesTest extends WPTestCase
{
    public function test_isolated_nodes_and_discovery_dates_are_private_before_paging(): void
    {
        $this->tester->haveOrigin();
        $nodes = helm(NodeRepository::class);
        $known = helm(UserNodeRepository::class);
        $pilot = self::factory()->user->create();
        $other = self::factory()->user->create();
        $nodes->create(0, 0, 0, NodeType::System);
        $point = $nodes->create(1, 1, 1);
        $hidden = $nodes->create(2, 2, 2, NodeType::System, visibility: NodeVisibility::Hidden);
        Date::withTestNow('2026-10-11 01:00:00', fn () => $known->upsert($pilot, $point->id));
        $known->upsert($pilot, $hidden->id);
        wp_set_current_user($pilot);
        $ability = wp_get_ability('helm/list-known-nodes');
        $first = $ability->execute(['per_page' => 1]);
        $this->assertSame(2, $first['total']);
        $this->assertTrue($first['has_more']);
        $this->assertSame($point->id, $first['nodes'][0]['node_id']);
        $this->assertSame('waypoint', $first['nodes'][0]['type']);
        $this->assertSame('2026-10-11 01:00:00', $first['nodes'][0]['discovered_at']);
        $request = new WP_REST_Request('GET', '/wp-abilities/v1/abilities/helm/list-known-nodes/run');
        $request->set_param('input', ['page' => 2, 'per_page' => 1]);
        $second = rest_do_request($request)->get_data();
        $this->assertSame($hidden->id, $second['nodes'][0]['node_id']);
        $this->assertSame('system', $second['nodes'][0]['type']);
        $this->assertFalse($second['has_more']);
        $this->assertSame([], wp_get_ability('helm/list-known-edges')->execute([])['edges']);

        wp_set_current_user($other);
        $this->assertSame(0, $ability->execute([])['total']);
        Date::withTestNow('2026-10-12 02:00:00', fn () => $known->upsert($other, $point->id));
        $mine = $ability->execute([]);
        $this->assertSame(1, $mine['total']);
        $this->assertSame('2026-10-12 02:00:00', $mine['nodes'][0]['discovered_at']);
        $this->assertSame([], rest_do_request($request)->get_data()['nodes']);
    }
}
