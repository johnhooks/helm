<?php

declare(strict_types=1);

namespace Tests\Wpunit\Discovery\Systems;

use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\Generation\DerelictBlueprint;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\NodeType;
use Helm\Products\Contracts\ProductRepository;
use Helm\Simulation\Environment;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;

/** @property WpunitTester $tester */
class RepositoryContractTest extends WPTestCase
{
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
        $observation = ['key' => 'deposit', 'kind' => 'deposit', 'label' => 'Iron', 'details' => ['remaining_units' => 20]];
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
            $changed = [...$observation, 'details' => ['remaining_units' => 15]];
            $this->assertFalse($repository->remember(1, $nodeId, $changed));
            $known = $repository->known(1, $nodeId);
            $this->assertSame($original, $known);
            $repository->updateObservation(1, $nodeId, $changed);
            $this->assertSame([...$changed, 'discovered_at' => $known[0]['discovered_at']], $repository->known(1, $nodeId)[0]);
            $this->assertIsString($known[0]['discovered_at']);
            unset($known[0]['discovered_at']);
            $snapshots[] = $known;
        }
        $this->assertSame([$observation], $snapshots[0]);
        $this->assertSame($snapshots[0], $snapshots[1]);
    }
}
