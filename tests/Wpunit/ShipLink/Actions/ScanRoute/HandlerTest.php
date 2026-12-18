<?php

declare(strict_types=1);

namespace Tests\Wpunit\ShipLink\Actions\ScanRoute;

use Helm\Lib\Date;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;

/**
 * @covers \Helm\ShipLink\Actions\ScanRoute\Handler
 * @property WpunitTester $tester
 */
class HandlerTest extends WPTestCase
{
    public function test_initializes_work_and_equipment_derived_state_without_charging(): void
    {
        $this->tester->haveSimulation();
        $origin = $this->tester->haveSimulationNode(0);
        $target = $this->tester->haveSimulationNode(1);
        $ship = $this->tester->haveSimulationShip('Explorer', 1, $origin->id);
        $core = $ship->power()->getCoreLife();
        $action = $this->tester->dispatchSimulationAction($ship->getId(), ActionType::ScanRoute, [
            'target_node_id' => $target->id, 'distance_ly' => 9999,
            'cycle_seconds' => 1, 'core_cost' => 0, 'core_budget' => 99999,
            'work_gain' => 99999, 'skill' => 99, 'sensor_range' => 99999,
            'sensor_quality' => 99, 'initial_distance' => 0,
            'min_ceiling' => 0, 'max_cycles' => 99999,
        ]);
        $this->assertSame(ActionStatus::Pending, $action->status);
        $this->assertArrayNotHasKey('profile', $action->runtime_state);
        $this->assertSame(['source_node_id', 'target_node_id'], array_keys($action->params));
        $this->assertSame(300, $action->runtime_state['cycleSeconds']);
        $this->assertSame(12.0, $action->runtime_state['powerPerHour']);
        $this->assertSame(1.0, $action->result['distance_ly']);
        $this->assertArrayNotHasKey('distance_ly', $action->params);
        foreach (['path', 'discovered_node_ids', 'discovered_edge_ids'] as $view) {
            $this->assertArrayNotHasKey($view, $action->result);
        }
        $this->assertSame(0.0, $action->runtime_state['work']);
        $this->assertSame(0.0, $action->runtime_state['spent']);
        $this->assertCount(10, $action->runtime_state);
        $this->assertSame(0, $action->runtime_state['missedSweeps']);
        $this->assertSame(Date::now()->getTimestamp() + 300, $action->deferred_until->getTimestamp());
        $this->assertSame($core, $ship->power()->getCoreLife());
    }
}
