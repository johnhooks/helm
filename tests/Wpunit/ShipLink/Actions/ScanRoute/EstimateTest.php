<?php

declare(strict_types=1);

namespace Tests\Wpunit\ShipLink\Actions\ScanRoute;

use Helm\Lib\Date;
use Helm\ShipLink\Actions\ScanRoute\Rules;
use Helm\ShipLink\Actions\ScanRoute\RuntimeState;
use lucatume\WPBrowser\TestCase\WPTestCase;

class EstimateTest extends WPTestCase
{
    public function test_progress_reports_next_sweep_crest_not_a_discovery_eta(): void
    {
        $simulation = $this->tester->haveSimulation();
        $origin = $this->tester->haveSimulationNode(0);
        $target = $this->tester->haveSimulationNode(1);
        $ship = $this->tester->haveSimulationShip('Explorer', 1, $origin->id);
        $action = $simulation->dispatch($ship->getId(), \Helm\ShipLink\ActionType::ScanRoute, ['target_node_id' => $target->id]);
        $before = $action->runtime_state;
        $public = (new \Helm\ShipLink\Resources\ActionResource($action))->toArray();
        $this->assertSame(3600, $public['result']['progress']['estimated_peak_seconds']);
        $this->assertSame(0.85, $public['result']['progress']['retune_retention']);
        $this->assertSame($before, $action->runtime_state);
        $this->assertArrayNotHasKey('runtime_state', $public);
        $this->assertArrayNotHasKey('progress', $action->result);
    }
}
