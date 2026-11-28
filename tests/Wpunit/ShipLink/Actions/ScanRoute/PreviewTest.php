<?php

declare(strict_types=1);

namespace Tests\Wpunit\ShipLink\Actions\ScanRoute;

use Helm\Lib\Date;
use Helm\ShipLink\Actions\ScanRoute\Preview;
use Helm\ShipLink\Actions\ScanRoute\Rules;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;

/** @property WpunitTester $tester */
class PreviewTest extends WPTestCase
{
    public function test_forecast_is_read_only_and_integrates_continuous_draw_and_recharge(): void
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
            $forecast = helm(Preview::class)->forecast($ship, [
                'source_node_id' => $origin->id,
                'target_node_id' => $target->id,
            ]);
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
        $growth = log(2) * 6.5 / 3 / Rules::POWER_DOUBLING_HOURS;
        $lastChance = 0.0;
        foreach ($forecast['points'] as $point) {
            $hours = $point['hours'];
            $expected = 100 + $forecast['recharge_per_hour'] * $hours - 24 * expm1($growth * $hours) / $growth;
            $this->assertEqualsWithDelta(max(0.0, $expected), $point['power'], 1e-8);
            $this->assertEqualsWithDelta(24 * exp($growth * $hours), $point['draw'], 1e-10);
            $this->assertGreaterThanOrEqual($lastChance, $point['chance']);
            $lastChance = $point['chance'];
        }
        $last = $forecast['points'][array_key_last($forecast['points'])];
        $this->assertEqualsWithDelta(0.0, $last['power'], 1e-8);
        $this->assertEqualsWithDelta($forecast['stop_after_seconds'], $last['hours'] * 3600, 1.0);
        // The backend still settles at checkpoints; the continuous estimate is close, not exact.
        while (!$action->status->isFinalState()) {
            $simulation->advanceToNextCheckpoint();
        }
        $this->assertSame(ActionStatus::Failed, $action->status);
        $this->assertSame('resource_exhausted', $action->result['stop_reason']);
        $this->assertEqualsWithDelta(
            $forecast['stop_after_seconds'],
            Date::now()->getTimestamp() - $now->getTimestamp(),
            2 * Rules::CHECKPOINT_SECONDS
        );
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
        // The continuous draw doubles exactly at hour eight.
        $point = $forecast['points'][96];
        $this->assertEqualsWithDelta(24.0, $point['draw'], 1e-10);
        $this->assertGreaterThan($forecast['points'][12]['draw'], $forecast['points'][13]['draw']);
    }

    public function test_recharge_fills_to_capacity_then_ramping_draw_drains_it_without_banking_overflow(): void
    {
        $this->tester->haveSimulation('continuous-recharge');
        $origin = $this->tester->haveSimulationNode(0);
        $target = $this->tester->haveSimulationNode(5);
        $ship = $this->tester->haveSimulationShip('Explorer', 1, $origin->id);
        $recharge = $ship->power()->getRegenRate();
        $this->tester->haveSimulationProduct('vrs_mk1', ['rate' => $recharge / 2, 'range' => 5.0]);
        $ship->getState()->power_full_at = Date::addSeconds(Date::now(), (int) (5 / $recharge * 3600));
        $forecast = helm(Preview::class)->forecast($ship, ['target_node_id' => $target->id]);
        $this->assertEqualsWithDelta(95.0, $forecast['initial_power'], 0.01);
        $this->assertNull($forecast['stop_after_seconds']);
        $this->assertGreaterThan($forecast['initial_power'], $forecast['points'][1]['power']);
        $this->assertEqualsWithDelta(100.0, $forecast['points'][96]['power'], 1e-8);
        $growth = log(2) / 8;
        $expected = 100 + $recharge * 4 - $recharge * expm1($growth * 4) / $growth;
        $last = $forecast['points'][array_key_last($forecast['points'])];
        $this->assertEqualsWithDelta($expected, $last['power'], 1e-8);
        foreach ($forecast['points'] as $point) {
            $this->assertLessThanOrEqual(100.0, $point['power'] - 1e-10);
        }
    }
}
