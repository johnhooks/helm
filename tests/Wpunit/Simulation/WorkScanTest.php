<?php

declare(strict_types=1);

namespace Tests\Wpunit\Simulation;

use Helm\Lib\Date;
use Helm\Core\ErrorCode;
use Helm\Navigation\Contracts\EdgeRepository;
use Helm\Navigation\Contracts\UserEdgeRepository;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\ActionCancellation;
use Helm\ShipLink\ActionProcessor;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Components\PowerMode;
use Helm\ShipLink\Actions\ScanRoute\Rules;
use Helm\ShipLink\Actions\ScanRoute\RuntimeState;
use Helm\ShipLink\Actions\ScanRoute\StopReason;
use Helm\ShipLink\Resources\ActionResource;
use Helm\Simulation\ScanRunner;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;

/**
 * @covers \Helm\ShipLink\Actions\ScanRoute\Resolver
 * @covers \Helm\ShipLink\Actions\ScanRoute\Rules
 * @property WpunitTester $tester
 */
class WorkScanTest extends WPTestCase
{
    private function scanResult(\Helm\ShipLink\Models\Action $action): array
    {
        return (new \Helm\ShipLink\Resources\ActionResource($action))->toArray()['result'];
    }

    private function scenario(float $distance = 0.5): array
    {
        $simulation = $this->tester->haveSimulation('work-scan');
        $this->tester->haveSimulationProduct('vrs_mk1', ['range' => 30.0]);
        $origin = $this->tester->haveSimulationNode(0);
        $target = $this->tester->haveSimulationNode($distance);
        $ship = $this->tester->haveSimulationShip('Explorer', 1, $origin->id);
        $action = $simulation->dispatch($ship->getId(), ActionType::ScanRoute, ['target_node_id' => $target->id]);
        return [$simulation, $ship, $action, $target];
    }

    public function test_cancellation_prevents_further_simulated_work_and_costs(): void
    {
        [$simulation, $ship, $action] = $this->scenario(20);
        $this->tester->haveSimulationRolls(0.0);
        $simulation->advanceToNextCheckpoint();
        $this->assertNotEmpty($this->scanResult($action)['discovered_edge_ids']);
        $runtime = $action->runtime_state;
        $edges = $this->scanResult($action)['discovered_edge_ids'];
        helm(ActionCancellation::class)->cancel($action->id);
        $this->assertSame(ActionStatus::Partial, $action->status);
        $this->assertSame('player_stopped', $action->result['stop_reason']);
        $this->assertNull($simulation->getShip($ship->getId())->getState()->current_action_id);
        $this->assertSame(0, $simulation->advance(86400)->processed);
        $this->assertSame($runtime, $action->runtime_state);
        $this->assertSame($edges, $this->scanResult($action)['discovered_edge_ids']);
    }

    public function test_catch_up_releases_at_the_limit_and_resumes_without_duplicate_cycles(): void
    {
        [$simulation, $ship, $action] = $this->scenario();
        $limit = ActionProcessor::MAX_PHASES_PER_ACTION;
        $cyclesDue = $limit + 5;
        // No useful work or discoveries: every overdue cycle remains available to drain.
        $this->tester->haveSimulationRolls(...array_fill(0, $cyclesDue * 2, 1.0));
        $cycleSeconds = $action->runtime_state['cycleSeconds'];
        $cycleCost = $action->runtime_state['powerPerHour'] * $cycleSeconds / 3600;

        $simulation->advance($cyclesDue * $cycleSeconds);
        $this->assertSame($limit, $action->runtime_state['completed']);
        $this->assertEqualsWithDelta($limit * $cycleCost, $action->runtime_state['spent'], 0.00001);
        $this->assertSame(ActionStatus::Running, $action->status);
        $this->assertNull($action->processing_at);
        $this->assertLessThanOrEqual(Date::now(), $action->deferred_until);
        $this->assertSame($action->id, $simulation->getShip($ship->getId())->getState()->current_action_id);

        $this->assertSame(1, $simulation->processReady()->processed);
        $this->assertSame($cyclesDue, $action->runtime_state['completed']);
        $this->assertEqualsWithDelta($cyclesDue * $cycleCost, $action->runtime_state['spent'], 0.00001);
        $this->assertNull($action->processing_at);
        $this->assertGreaterThan(Date::now(), $action->deferred_until);
        $this->assertSame(0, $simulation->processReady()->processed);
    }

    public function test_power_mode_changes_apply_after_the_current_cycle(): void
    {
        [$simulation, $ship, $action] = $this->scenario();
        $this->tester->haveSimulationRolls(1.0, 1.0);
        $old = $action->runtime_state;
        $due = $action->deferred_until;
        $ship->getState()->power_mode = PowerMode::Overdrive;
        $simulation->advanceToNextCheckpoint();
        $this->assertEqualsWithDelta($old['powerPerHour'] / 12, $action->runtime_state['spent'], 1e-10);
        $this->assertEqualsWithDelta($old['workPerHour'] / 12, $action->runtime_state['work'], 1e-10);
        $this->assertEqualsWithDelta(13.52, $action->runtime_state['powerPerHour'], 1e-10);
        $this->assertEquals(Date::addSeconds($due, 300), $action->deferred_until);
        $simulation->advanceToNextCheckpoint();
        $this->assertEqualsWithDelta(($old['powerPerHour'] + 13.52) / 12, $action->runtime_state['spent'], 1e-10);
    }

    public function test_misses_build_work_and_retune_retains_it_without_public_records(): void
    {
        [$simulation, $ship, $action] = $this->scenario();
        $this->tester->haveSimulationRolls(...array_fill(0, 24, 1.0));
        $core = $ship->power()->getCoreLife();
        $result = $action->result;
        $rate = $action->runtime_state['workPerHour'];
        for ($i = 0; $i < 12; $i++) {
            $simulation->advanceToNextCheckpoint();
        }
        $this->assertEqualsWithDelta($rate * 0.85, $action->runtime_state['work'], 1e-10);
        $this->assertSame(Date::now()->getTimestamp(), $action->runtime_state['sweepStartedAt']);
        $this->assertSame($result, $action->result);
        $this->assertEquals($core, $ship->power()->getCoreLife());
        $state = $action->runtime_state;
        $public = (new ActionResource($action))->toArray();
        $this->assertSame($state, $action->runtime_state);
        $this->assertArrayNotHasKey('runtime_state', $public);
        $this->assertArrayNotHasKey('progress', $action->result);
        $this->assertSame(0, $simulation->processReady()->processed);
    }

    public function test_first_checkpoint_can_discover_and_resets_work(): void
    {
        [$simulation, $ship, $action, $target] = $this->scenario();
        $this->tester->haveSimulationRolls(0.0);
        $simulation->advanceToNextCheckpoint();
        $this->assertSame(ActionStatus::Fulfilled, $action->status);
        $this->assertContains($target->id, $this->scanResult($action)['discovered_node_ids']);
        $this->assertSame(1, $action->runtime_state['completed']);
        $this->assertSame(0.0, $action->runtime_state['work']);
    }

    public function test_discovery_continues_from_public_path_and_survives_a_state_reload(): void
    {
        [$simulation, $ship, $action] = $this->scenario(20);
        $this->tester->haveSimulationRolls(0.0, 1.0);
        $simulation->advanceToNextCheckpoint();
        $this->assertSame(ActionStatus::Running, $action->status);
        $this->assertCount(1, $action->result['discoveries']);
        $this->assertCount(2, $this->scanResult($action)['path']);
        $this->assertArrayNotHasKey('source', $action->runtime_state);
        $this->assertArrayNotHasKey('depth', $action->runtime_state);
        $this->assertSame(0.0, $action->runtime_state['work']);
        $before = $action->result;
        $action->runtime_state = RuntimeState::fromArray(json_decode(wp_json_encode($action->runtime_state), true))->toArray();
        $simulation->advanceToNextCheckpoint();
        $this->assertSame($before, $action->result);
        $this->assertGreaterThan(0, $action->runtime_state['work']);
    }

    public function test_overdue_processing_matches_individual_checkpoints(): void
    {
        $runner = new ScanRunner();
        $config = ['trials' => 1, 'seed' => 'catchup-scan', 'distance_ly' => 2.416];
        $regular = $runner->run($config);
        $overdue = $runner->run($config + ['catch_up' => true]);
        $this->assertSame($regular['runs'], $overdue['runs']);
    }

    public function test_resource_failure_resumes_work_and_discoveries_using_the_submitted_origin(): void
    {
        [$simulation, $ship, $action, $target] = $this->scenario(20);
        $this->tester->haveSimulationRolls(0.0, 1.0);
        $simulation->advanceToNextCheckpoint();
        $simulation->advanceToNextCheckpoint();
        $work = $action->runtime_state['work'];
        $discoveries = $action->result['discoveries'];
        $this->assertGreaterThan(0, $work);
        $this->assertCount(1, $discoveries);
        $ship->getState()->power_full_at = Date::addSeconds($action->deferred_until, 36000);
        $simulation->advanceToNextCheckpoint();
        $this->assertSame(ActionStatus::Failed, $action->status);
        $resumed = $simulation->dispatch($ship->getId(), ActionType::ScanRoute, ['target_node_id' => $target->id]);
        $this->assertSame($work, $resumed->runtime_state['work']);
        $this->assertSame($discoveries, $resumed->result['discoveries']);
        $this->assertSame($this->scanResult($action)['path'], $this->scanResult($resumed)['path']);
        $this->assertSame(0, $resumed->runtime_state['completed']);
        $this->assertSame(0.0, $resumed->runtime_state['spent']);
        foreach (['path', 'discovered_edge_ids', 'discovered_node_ids'] as $view) {
            $this->assertArrayNotHasKey($view, $resumed->result);
        }
    }

    public function test_manual_stop_restarts_without_work_but_keeps_discoveries(): void
    {
        [$simulation, $ship, $action, $target] = $this->scenario(20);
        $this->tester->haveSimulationRolls(0.0, 1.0);
        $simulation->advanceToNextCheckpoint();
        $simulation->advanceToNextCheckpoint();
        $this->assertGreaterThan(0, $action->runtime_state['work']);
        helm(ActionCancellation::class)->cancel($action->id);
        $resumed = $simulation->dispatch($ship->getId(), ActionType::ScanRoute, ['target_node_id' => $target->id]);
        $this->assertSame(0.0, $resumed->runtime_state['work']);
        $this->assertSame($action->result['discoveries'], $resumed->result['discoveries']);
    }

    public function test_completed_destination_cannot_be_submitted_again(): void
    {
        [$simulation, $ship, $action, $target] = $this->scenario();
        $this->tester->haveSimulationRolls(0.0);
        $simulation->advanceToNextCheckpoint();
        $this->assertSame(ActionStatus::Fulfilled, $action->status);
        try {
            $simulation->dispatch($ship->getId(), ActionType::ScanRoute, ['target_node_id' => $target->id]);
            $this->fail('Expected a completed corridor to be rejected.');
        } catch (ActionException $error) {
            $this->assertSame(ErrorCode::NavigationAlreadyAtTarget, $error->errorCode);
        }
    }

    public function test_scan_exhaustion_blocks_jump_until_recharged(): void
    {
        [$simulation, $ship, $scan, $target] = $this->scenario();
        $coreBefore = $ship->power()->getCoreLife();
        $ship->getState()->power_full_at = Date::addSeconds($scan->deferred_until, 36000);
        $simulation->advanceToNextCheckpoint();
        $this->assertSame(ActionStatus::Failed, $scan->status);
        $this->assertSame('helm.ship.insufficient_power', $scan->result['error']['code']);
        $this->assertNull($ship->getState()->current_action_id);
        $this->assertSame($coreBefore, $ship->power()->getCoreLife());
        $edge = helm(EdgeRepository::class)->create($ship->navigation()->getCurrentPosition(), $target->id, 0.5);
        helm(UserEdgeRepository::class)->upsert(1, $edge->id);
        $params = ['from_node_id' => $edge->nodeAId, 'target_node_id' => $target->id, 'route' => [$edge->id]];
        try {
            $simulation->dispatch($ship->getId(), ActionType::Jump, $params);
            $this->fail('A depleted ship must not begin a jump.');
        } catch (ActionException $error) {
            $this->assertSame(ErrorCode::ShipInsufficientPower, $error->errorCode);
        }
        $simulation->advance(36000);
        $this->assertSame(ActionStatus::Failed, $scan->status);
        $powerBefore = $ship->power()->getCurrentPower();
        $jump = $simulation->dispatch($ship->getId(), ActionType::Jump, $params);
        $this->assertLessThan($powerBefore, $ship->power()->getCurrentPower());
        $simulation->advanceUntilIdle();
        $this->assertSame(ActionStatus::Fulfilled, $jump->status);
        $this->assertSame($target->id, $ship->navigation()->getCurrentPosition());
    }
}
