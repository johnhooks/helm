<?php

declare(strict_types=1);

namespace Tests\Wpunit\ShipLink\Actions\ScanRoute;

use Helm\Lib\Date;
use Helm\ShipLink\Actions\ScanRoute\Preview;
use Helm\ShipLink\Actions\ScanRoute\Rules;
use Helm\ShipLink\Actions\ScanRoute\RuntimeState;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;

/** @property WpunitTester $tester */
class PreviewTest extends WPTestCase
{
    public function test_forecast_is_read_only_and_matches_actual_checkpoints_until_power_exhaustion(): void
    {
        $simulation = $this->tester->haveSimulation('preview-parity');
        $this->tester->haveSimulationProduct('vrs_mk1', ['rate' => 24.0, 'range' => 3.0]);
        $origin = $this->tester->haveSimulationNode(0);
        $target = $this->tester->haveSimulationNode(6.5);
        $ship = $this->tester->haveSimulationShip('Explorer', 1, $origin->id);
        $before = $ship->getState()->toArray();
        $now = Date::now();
        $writes = [];
        $nodeReads = 0;
        $capture = static function (string $query) use (&$writes, &$nodeReads): string {
            if (str_contains($query, 'helm_nav_nodes') && str_starts_with(ltrim($query), 'SELECT')) {
                $nodeReads++;
            }
            if (preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $query)) {
                $writes[] = $query;
            }
            return $query;
        };
        add_filter('query', $capture);
        try {
            $forecast = helm(Preview::class)->forecast($ship, ['source_node_id' => $origin->id, 'target_node_id' => $target->id]);
        } finally {
            remove_filter('query', $capture);
        }
        $this->assertSame([], $writes);
        $this->assertLessThan(20, $nodeReads);
        $this->assertSame($before, $ship->getState()->toArray());
        $this->assertEquals($now, Date::now());
        $this->assertNotNull($forecast['stop_after_seconds']);
        $this->tester->haveSimulationRolls(...array_fill(0, count($forecast['points']), 1.0));
        $action = $simulation->dispatch($ship->getId(), ActionType::ScanRoute, ['target_node_id' => $target->id]);
        $survival = 1.0;
        foreach (array_slice($forecast['points'], 1) as $point) {
            $state = RuntimeState::fromArray($action->runtime_state);
            $due = $action->deferred_until;
            $cost = $state->powerPerHour * $state->cycleSeconds / 3600;
            if ($ship->power()->getCurrentPower($due) >= $cost) {
                $survival *= 1 - Rules::nextChance($state, $due->getTimestamp());
            }
            $this->assertEqualsWithDelta($state->powerPerHour, $point['draw'], 1e-10);
            $simulation->advanceToNextCheckpoint();
            $this->assertEqualsWithDelta($ship->power()->getCurrentPower(), $point['power'], 1e-10);
            $this->assertEqualsWithDelta(1 - $survival, $point['chance'], 1e-10);
        }
        $this->assertSame(ActionStatus::Failed, $action->status);
        $this->assertSame('resource_exhausted', $action->result['stop_reason']);
        $this->assertSame($forecast['stop_after_seconds'], Date::now()->getTimestamp() - $now->getTimestamp());
    }

    public function test_ramp_keeps_growing_across_a_sweep_retune(): void
    {
        $simulation = $this->tester->haveSimulation('ramp-retune');
        $this->tester->haveSimulationProduct('vrs_mk1', ['rate' => 12.0, 'range' => 5.0]);
        $origin = $this->tester->haveSimulationNode(0);
        $target = $this->tester->haveSimulationNode(5);
        $ship = $this->tester->haveSimulationShip('Explorer', 1, $origin->id);
        $forecast = helm(Preview::class)->forecast($ship, ['target_node_id' => $target->id]);
        $this->assertSame(12.0, $forecast['points'][0]['draw']);
        // Draw at the start of hour eight doubles; it is charged at the next checkpoint.
        $point = $forecast['points'][97];
        $this->assertEqualsWithDelta(24.0, $point['draw'], 1e-10);
        $this->assertGreaterThan($forecast['points'][12]['draw'], $forecast['points'][13]['draw']);
    }
}
