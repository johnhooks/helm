<?php

declare(strict_types=1);

namespace Tests\Wpunit\Simulation;

use Helm\Database\Contracts\Transactions;
use Helm\Database\LockUnavailableException;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Lib\Date;
use Helm\Events\Contracts\EventDispatcher;
use Helm\Navigation\Contracts\RandomSource;
use Helm\Navigation\Contracts\UserEdgeRepository;
use Helm\Navigation\Contracts\UserNodeRepository;
use Helm\Products\Contracts\ProductRepository;
use Tests\Support\FakeEventDispatcher;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\NodeType;
use Helm\ShipLink\ActionProcessor;
use Helm\ShipLink\ActionResolver;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\Simulation\Environment;
use Helm\Simulation\Simulation;
use Helm\Stars\Star;
use lucatume\WPBrowser\TestCase\WPTestCase;
use RuntimeException;

class ActionAtomicityTest extends WPTestCase
{
    public function tear_down(): void
    {
        Date::setTestNow();
        parent::tear_down();
    }

    public function test_failed_scan_grant_rolls_back_the_checkpoint_and_retries_once(): void
    {
        Date::setTestNow(Date::now());
        $container = Environment::create('scan-atomicity');
        $events = new FakeEventDispatcher();
        $container->singleton(EventDispatcher::class, $events);
        $container->get(RandomSource::class)->setRolls([0.0, 0.0]);
        $sim = $container->get(Simulation::class);
        $container->get(ProductRepository::class)->findBySlug('vrs_mk1')->range = 30.0;
        $nodes = $container->get(NodeRepository::class);
        $origin = $nodes->create(0, 0, 0, NodeType::System);
        $target = $nodes->create(20, 0, 0, NodeType::System);
        $ship = $sim->createShipAtNode('Explorer', 1, $origin->id);
        $action = $sim->dispatch($ship->getId(), ActionType::ScanRoute, ['target_node_id' => $target->id]);
        $events->reset();
        $edges = $container->get(UserEdgeRepository::class);
        $known = $container->get(UserNodeRepository::class);
        $broken = $this->createMock(UserEdgeRepository::class);
        $fail = true;
        $broken->method('upsert')->willReturnCallback(static function ($user, $edge) use ($edges, &$fail): bool {
            $inserted = $edges->upsert($user, $edge);
            if ($fail) {
                $fail = false;
                throw new RuntimeException('Injected checkpoint failure');
            }
            return $inserted;
        });
        $container->singleton(UserEdgeRepository::class, $broken);
        $sim->advanceToNextCheckpoint();
        $this->assertSame(1, $action->attempts);
        $this->assertSame([], $action->result['discoveries']);
        $this->assertSame(0, $action->runtime_state['completed']);
        $this->assertSame(0, $edges->count(1));
        $this->assertSame(0, $known->paginate(1, NodeType::Waypoint)['total']);
        $this->assertSame(0, $events->dispatchedCount());
        $sim->runFor(60);
        $this->assertSame(0, $action->attempts);
        $this->assertCount(1, $action->result['discoveries']);
        $this->assertSame(1, $edges->count(1));
        $this->assertSame(1, $known->paginate(1, NodeType::Waypoint)['total']);
        $this->assertGreaterThan(0, $events->dispatchedCount());
    }

    public function test_failed_mining_checkpoint_keeps_earlier_awards_but_rolls_back_its_own_cargo(): void
    {
        $container = Environment::create('mining-atomicity');
        $sim = $container->get(Simulation::class);
        $node = $container->get(NodeRepository::class)->create(0, 0, 0, NodeType::System);
        $sim->setSystem($node->id, new Star('SOL', 'Sol', 'G2V', 0, 0, 0));
        $ship = $sim->createShipAtNode('Miner', 1, $node->id);
        $repo = $container->get(DiscoveryRepository::class);
        $repo->addScanWork(1, $node->id, 'resources', 20);
        $scan = $sim->dispatch($ship->getId(), ActionType::Survey, ['node_id' => $node->id, 'focus' => 'system']);
        $sim->runFor(300);
        $sim->stop($scan->id);
        $broken = $this->createMock(DiscoveryRepository::class);
        $broken->method('deposit')->willReturnCallback(fn ($nodeId, $key, $lock = false) => $repo->deposit($nodeId, $key, $lock));
        $writes = 0;
        $broken->method('setRemainingUnits')->willReturnCallback(static function ($nodeId, $key, $units) use ($repo, &$writes): void {
            if (++$writes === 2) {
                throw new RuntimeException('Injected persistence failure');
            }
            $repo->setRemainingUnits($nodeId, $key, $units);
        });
        $broken->method('remember')->willReturnCallback(fn ($userId, $nodeId, $find) => $repo->remember($userId, $nodeId, $find));
        $container->singleton(DiscoveryRepository::class, $broken);
        $action = $sim->dispatch($ship->getId(), ActionType::Mine, ['node_id' => $node->id, 'discovery_key' => $scan->result['discoveries'][0]['key']]);
        $sim->runFor(60);
        $before = $repo->deposit($node->id, $scan->result['discoveries'][0]['key'])['remaining_units'];
        $sim->runFor(60);
        $this->assertSame(ActionStatus::Running, $action->status);
        $this->assertSame(1, $action->attempts);
        $this->assertEquals(Date::addSeconds(Date::now(), 60), $action->retry_at);
        $this->assertSame(10, $sim->cargoItems($ship->getId())[0]->quantity);
        $this->assertSame(10, $action->result['quantity']);
        $this->assertSame($before, $repo->deposit($node->id, $scan->result['discoveries'][0]['key'])['remaining_units']);
        $this->assertSame($action->id, $sim->getShip($ship->getId())->getState()->current_action_id);
        $sim->runFor(60);
        $this->assertSame(0, $action->attempts);
        $this->assertNull($action->retry_at);
        $this->assertSame($action->result['quantity'], $sim->cargoItems($ship->getId())[0]->quantity);
    }

    public function test_failed_salvage_checkpoint_restores_actual_equipment_ownership(): void
    {
        $container = Environment::create('salvage-atomicity');
        $sim = $container->get(Simulation::class);
        $node = $container->get(NodeRepository::class)->create(0, 0, 0, NodeType::System);
        $sim->setSystem($node->id, new Star('SOL', 'Sol', 'G2V', 0, 0, 0));
        $ship = $sim->createShipAtNode('Salvager', 1, $node->id);
        $repo = $container->get(DiscoveryRepository::class);
        $repo->addScanWork(1, $node->id, 'salvage', 20);
        $scan = $sim->dispatch($ship->getId(), ActionType::Survey, ['node_id' => $node->id, 'focus' => 'system']);
        $sim->runFor(300);
        $sim->stop($scan->id);
        $wreckId = (int) $repo->wreck($node->id, $scan->result['discoveries'][0]['key'])['ship_post_id'];
        $inventory = $container->get(InventoryRepository::class);
        $item = $inventory->findAtLocation(0, LocationType::Ship, $wreckId)[0];
        $before = $item->toArray();
        $broken = $this->createMock(DiscoveryRepository::class);
        $broken->method('wreck')->willReturnCallback(fn ($nodeId, $key, $lock = false) => $repo->wreck($nodeId, $key, $lock));
        $broken->method('setWreckStatus')->willThrowException(new RuntimeException('Injected wreck write failure'));
        $container->singleton(DiscoveryRepository::class, $broken);
        $action = $sim->dispatch($ship->getId(), ActionType::Salvage, ['node_id' => $node->id, 'discovery_key' => $scan->result['discoveries'][0]['key']]);
        $sim->runFor(60);
        $this->assertSame(ActionStatus::Running, $action->status);
        $this->assertSame(1, $action->attempts);
        $this->assertEquals(Date::addSeconds(Date::now(), 60), $action->retry_at);
        $this->assertSame([], $sim->cargoItems($ship->getId()));
        $this->assertSame($before, $inventory->find($item->id)->toArray());
        $this->assertSame('salvageable', $repo->wreck($node->id, $scan->result['discoveries'][0]['key'])['status']);
    }

    /** @dataProvider retryActions */
    public function test_transient_ship_lock_releases_claim_and_retries_the_original_checkpoint(ActionType $type): void
    {
        $container = Environment::create('retry-atomicity');
        $sim = $container->get(Simulation::class);
        $node = $container->get(NodeRepository::class)->create(0, 0, 0, NodeType::System);
        $sim->setSystem($node->id, new Star('SOL', 'Sol', 'G2V', 0, 0, 0));
        $ship = $sim->createShipAtNode('Surveyor', 1, $node->id);
        $params = ['node_id' => $node->id];
        if ($type !== ActionType::Survey) {
            $focus = $type === ActionType::Mine ? 'resources' : 'salvage';
            $container->get(DiscoveryRepository::class)->addScanWork(1, $node->id, $focus, 20);
            $scan = $sim->dispatch($ship->getId(), ActionType::Survey, ['node_id' => $node->id, 'focus' => 'system']);
            $sim->runFor(300);
            $sim->stop($scan->id);
            $params['discovery_key'] = $scan->result['discoveries'][0]['key'];
        }
        $action = $sim->dispatch($ship->getId(), $type, $params);
        $cycle = $action->result['cycle_seconds'];

        $due = $action->deferred_until;
        $states = $container->get(ShipStateRepository::class);
        $busy = $this->createMock(ShipStateRepository::class);
        $attempts = 0;
        $busy->method('lockForUpdate')->willReturnCallback(static function ($id) use ($states, &$attempts): ?int {
            if (++$attempts === 1) {
                throw new LockUnavailableException('Injected lock contention');
            }
            return $states->lockForUpdate($id);
        });
        $busy->method('find')->willReturnCallback(fn ($id) => $states->find($id));
        $busy->method('update')->willReturnCallback(fn ($state) => $states->update($state));
        $container->singleton(ShipStateRepository::class, $busy);
        $container->singleton(ActionResolver::class);
        $container->singleton(ActionProcessor::class);
        $processor = $container->get(ActionProcessor::class);
        Date::setTestNow($due);
        $result = $processor->processReady();
        $this->assertSame(1, $result->total());
        $this->assertSame(1, $result->retried);
        $this->assertSame(0, $result->failed);
        $this->assertFalse($action->status->isFinalState());
        $this->assertSame($due, $action->deferred_until);
        $this->assertNull($action->processing_at);
        $this->assertSame($action->id, $states->find($ship->getId())->current_action_id);
        $this->assertSame(0, $processor->processReady()->total());
        Date::advanceTestNow(60);
        $this->assertSame(1, $processor->processReady()->processed);
        // A minute of backoff makes a second mining checkpoint due.
        $cycles = $type === ActionType::Mine ? 2 : 1;
        $this->assertSame($cycles, $action->result['completed_cycles']);
        if ($action->status->isFinalState()) {
            $this->assertNull($action->deferred_until);
        } else {
            $this->assertEquals(Date::addSeconds($due, $cycle * $cycles), $action->deferred_until);
        }
    }

    /** @return array<string, array{ActionType}> */
    public static function retryActions(): array
    {
        return ['survey' => [ActionType::Survey], 'mining' => [ActionType::Mine], 'salvage' => [ActionType::Salvage]];
    }

    public function test_nested_rollback_restores_stored_models_counters_and_discovery_state(): void
    {
        $container = Environment::create('nested-memory-atomicity');
        $sim = $container->get(Simulation::class);
        $node = $container->get(NodeRepository::class)->create(0, 0, 0, NodeType::System);
        $ship = $sim->createShipAtNode('Outer', 1, $node->id);
        $state = $ship->getState();
        $transactions = $container->get(Transactions::class);
        $discoveries = $container->get(DiscoveryRepository::class);
        $transactions->begin();
        $state->hull_integrity = 90.0;
        $transactions->begin();
        $state->hull_integrity = 80.0;
        $discoveries->addScanWork(1, $node->id, 'survey', 7);
        $inner = $sim->createShipAtNode('Rolled back', 1, $node->id);
        $transactions->rollback();
        $this->assertSame(90.0, $state->hull_integrity);
        $this->assertSame(0.0, $discoveries->scanWork(1, $node->id, 'survey'));
        $replacement = $sim->createShipAtNode('Replacement', 1, $node->id);
        $this->assertSame($inner->getId(), $replacement->getId());
        $transactions->rollback();
        $this->assertSame(100.0, $state->hull_integrity);
        $this->assertFalse($container->get(ShipStateRepository::class)->exists($replacement->getId()));
    }
}
