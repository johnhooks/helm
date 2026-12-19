<?php

declare(strict_types=1);

namespace Tests\Wpunit\Discovery\Systems;

use Helm\Lib\Date;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\DiscoveryKind;
use Helm\Discovery\Systems\DiscoveryService;
use Helm\Discovery\Systems\Generation\DerelictBlueprint;
use Helm\Discovery\Systems\Observation;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\NodeType;
use Helm\Products\Contracts\ProductRepository;
use Helm\Simulation\Environment;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;

/** @property WpunitTester $tester */
class RepositoryContractTest extends WPTestCase
{
    public function test_recovery_requires_the_exact_private_observation_in_both_repositories(): void
    {
        $this->tester->haveOrigin();
        $simulation = Environment::create('known-target');
        $at = Date::fromString('2026-10-01 15:30:00');
        $wreck = new Observation('wreck-1', DiscoveryKind::Wreck, 'Derelict', ['status' => 'salvageable'], $at);
        $adapters = [
            [helm(DiscoveryRepository::class), helm(DiscoveryService::class)],
            [$simulation->get(DiscoveryRepository::class), $simulation->get(DiscoveryService::class)],
        ];
        foreach ($adapters as [$repository, $service]) {
            $repository->remember(1, 7, $wreck);
            $original = $repository->known(1, 7)[0];
            $keys = ['WRECK-1', 'missing', 'wreck-1 ', 'wreck-1'];
            $this->assertSame([], $repository->knownKeys(1, 7, []));
            $this->assertSame(['wreck-1'], $repository->knownKeys(1, 7, $keys));
            $this->assertSame([], $repository->knownKeys(2, 7, $keys));
            $this->assertSame([], $repository->knownKeys(1, 8, $keys));
            $this->assertEquals($original, $service->findKnownTarget(1, 7, 'wreck-1', DiscoveryKind::Wreck));
            $this->assertNull($service->findKnownTarget(2, 7, 'wreck-1', DiscoveryKind::Wreck));
            $this->assertNull($service->findKnownTarget(1, 8, 'wreck-1', DiscoveryKind::Wreck));
            $this->assertNull($service->findKnownTarget(1, 7, 'wreck-1', DiscoveryKind::Deposit));
            foreach (['missing', 'WRECK-1', 'wreck-1 '] as $key) {
                $this->assertNull($repository->knownByKey(1, 7, $key));
                $this->assertNull($service->findKnownTarget(1, 7, $key, DiscoveryKind::Wreck));
            }
            $wreckUpdate = $wreck->withWreckStatus('stripped');
            $repository->updateObservation(1, 7, $wreckUpdate);
            $updated = $service->findKnownTarget(1, 7, 'wreck-1', DiscoveryKind::Wreck);
            $this->assertEquals($wreckUpdate, $updated);
            $this->assertSame('salvageable', $original->details['status']);
            $this->assertSame('2026-10-01 15:30:00', $updated->toArray()['discovered_at']);
        }
    }

    public function test_database_and_memory_return_the_same_normalized_target_snapshots(): void
    {
        $this->tester->haveOrigin();
        $star = $this->tester->haveStar(['id' => 'REPOSITORY_CONTRACT']);
        $databaseNode = $this->tester->getNodeForStar($star)->id;
        $database = helm(DiscoveryRepository::class);
        $memoryContainer = Environment::create('repository-contract');
        $memoryNode = $memoryContainer->get(NodeRepository::class)->create(0, 0, 0, NodeType::System)->id;
        $memory = $memoryContainer->get(DiscoveryRepository::class);
        $product = helm(ProductRepository::class)->findBySlug('acu_mk1');
        $at = Date::fromString('2026-10-01 15:30:00');
        $observation = new Observation('deposit', DiscoveryKind::Deposit, 'Iron', ['remaining_units' => 20], $at);
        $snapshots = [];
        foreach ([[$database, $databaseNode], [$memory, $memoryNode]] as [$repository, $nodeId]) {
            $repository->ensureDeposit($nodeId, 'deposit', 'iron_ore', 20);
            $repository->setRemainingUnits($nodeId, 'deposit', 15);
            $repository->ensureDeposit($nodeId, 'deposit', 'iron_ore', 20);
            $deposit = $repository->deposit($nodeId, 'deposit');
            $this->assertSame([
                'node_id' => $nodeId, 'discovery_key' => 'deposit', 'resource_slug' => 'iron_ore',
                'initial_units' => 20, 'remaining_units' => 15,
            ], $deposit);
            $repository->createWreck($nodeId, 'wreck', new DerelictBlueprint('Derelict', $product));
            $wreck = $repository->wreck($nodeId, 'wreck');
            $this->assertSame(['node_id', 'discovery_key', 'ship_post_id', 'status', 'ship'], array_keys($wreck));
            $this->assertSame($nodeId, $wreck['node_id']);
            $this->assertIsInt($wreck['ship_post_id']);
            $this->assertSame('salvageable', $wreck['status']);
            $this->assertSame(['owner_id' => 0, 'node_id' => $nodeId, 'current_action_id' => null], $wreck['ship']);
            $this->assertTrue($repository->remember(1, $nodeId, $observation));
            $original = $repository->known(1, $nodeId);
            $changed = new Observation('deposit', DiscoveryKind::Deposit, 'Iron', ['remaining_units' => 15], Date::addSeconds($at, 60));
            $this->assertFalse($repository->remember(1, $nodeId, $changed));
            $known = $repository->known(1, $nodeId);
            $this->assertEquals($original, $known);
            $repository->updateObservation(1, $nodeId, $changed);
            $updated = $repository->known(1, $nodeId)[0];
            $this->assertSame($changed->details, $updated->details);
            $this->assertEquals($at, $updated->discoveredAt);
            $snapshots[] = $known[0]->toArray();
        }
        $this->assertSame($observation->toArray(), $snapshots[0]);
        $this->assertSame($snapshots[0], $snapshots[1]);
    }
}
