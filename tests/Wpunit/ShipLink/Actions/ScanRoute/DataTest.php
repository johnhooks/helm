<?php

declare(strict_types=1);

namespace Tests\Wpunit\ShipLink\Actions\ScanRoute;

use Helm\ShipLink\Actions\ScanRoute\Params;
use Helm\ShipLink\Actions\ScanRoute\Result;
use Helm\ShipLink\Actions\ScanRoute\RuntimeState;
use lucatume\WPBrowser\TestCase\WPTestCase;

class DataTest extends WPTestCase
{
    public function test_params_preserve_origin_target_and_scan_settings(): void
    {
        $params = Params::fromArray([
            'target_node_id' => '9',
            'source_node_id' => '2',
            'intensity' => 'fast',
        ]);
        $this->assertSame(2, $params->sourceNodeId);
        $this->assertSame(9, $params->targetNodeId);
        $this->assertSame('fast', $params->intensity);
        $this->assertSame(2, $params->toArray()['source_node_id']);
        $this->assertArrayNotHasKey('from_node_id', $params->toArray());
        $this->assertSame($params->toArray(), Params::fromArray($params->toArray())->toArray());
    }

    public function test_draft_params_do_not_invent_server_context(): void
    {
        $params = Params::fromArray(['target_node_id' => 9]);
        $this->assertNull($params->sourceNodeId);
        $this->assertSame(['target_node_id' => 9], $params->toArray());
    }

    public function test_empty_result_persists_only_distance_and_discovery_facts(): void
    {
        $result = new Result(distanceLy: 2.0);
        $expected = ['discoveries' => [], 'distance_ly' => 2.0];
        $this->assertSame($expected, $result->toArray());
        $this->assertSame($expected, Result::fromArray($expected)->toArray());
        $public = $result->toPublicArray(new Params(sourceNodeId: 1, targetNodeId: 9));
        $this->assertSame([1], $public['path']);
        $this->assertSame([], $public['discovered_edge_ids']);
        $this->assertSame([], $public['discovered_node_ids']);
    }

    public function test_public_projection_preserves_order_deduplicates_ids_and_never_persists_views(): void
    {
        $stored = [
            'discoveries' => [
                ['discovered_node_id' => 3, 'discovered_edge_id' => 12],
                ['discovered_node_id' => 1, 'discovered_edge_id' => 12],
            ],
            'distance_ly' => 4.5,
            'error' => ['code' => 'interrupted'],
        ];
        $result = Result::fromArray($stored);
        $public = $result->toPublicArray(new Params(sourceNodeId: 1, targetNodeId: 9));
        $this->assertSame([1, 3, 1], $public['path']);
        $this->assertSame([12], $public['discovered_edge_ids']);
        $this->assertSame([3, 1], $public['discovered_node_ids']);
        $this->assertSame(3, $public['discoveries'][1]['from_node_id']);
        $this->assertSame(9, $public['discoveries'][1]['target_node_id']);
        $this->assertEquals($stored, $result->toArray());
        $this->assertEquals($stored, Result::fromArray($public + ['progress' => ['work' => 100]])->toArray());
    }

    public function test_runtime_round_trip_preserves_only_required_execution_values(): void
    {
        $state = new RuntimeState(work: 25.5, sweepStartedAt: 1795482000, spent: 8.0, completed: 12, requiredWork: 100.0, missedSweeps: 1);
        $stored = json_decode(wp_json_encode($state->toArray()), true);
        $this->assertSame($state->toArray(), RuntimeState::fromArray($stored)->toArray());
        $this->assertCount(10, $stored);
        $this->assertSame(1, $stored['missedSweeps']);
        unset($stored['missedSweeps']);
        $this->assertSame(0, RuntimeState::fromArray($stored)->missedSweeps);
        $this->assertArrayNotHasKey('source', $stored);
        $this->assertArrayNotHasKey('depth', $stored);
        $this->assertArrayNotHasKey('history', $stored);
    }
}
