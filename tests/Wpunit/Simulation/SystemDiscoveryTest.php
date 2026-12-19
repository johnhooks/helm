<?php

declare(strict_types=1);

namespace Tests\Wpunit\Simulation;

use Helm\Database\Contracts\Transactions;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\DiscoveryKind;
use Helm\Discovery\Systems\DiscoveryService;
use Helm\Discovery\Systems\Contracts\SystemCatalog;
use Helm\Discovery\Systems\Generation\CandidateGenerator;
use Helm\Discovery\Systems\Generation\SurveyCandidate;
use Helm\Discovery\Systems\Generation\DepositCandidate;
use Helm\Discovery\Systems\Generation\WreckCandidate;
use Helm\Generation\ResourceType;
use Helm\Discovery\Systems\Observation;
use Helm\Discovery\Systems\SearchKind;
use Helm\Discovery\Systems\ScanFocus;
use Helm\ShipLink\Actions\SystemScan\Rules as ScanRules;
use RuntimeException;
use Helm\Discovery\Systems\SearchProgress;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Inventory\Models\Item;
use Helm\Lib\Date;
use Helm\Navigation\Contracts\EdgeRepository;
use Helm\Navigation\Contracts\UserEdgeRepository;
use Helm\Navigation\NodeType;
use Helm\Products\Contracts\ProductRepository;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\ActionResolver;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;
use Helm\Simulation\Memory\MemorySystemCatalog;
use Helm\Simulation\Simulation;
use Helm\Stars\Star;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;
use Helm\Simulation\Environment;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Core\ErrorCode;
use Helm\ShipLink\Components\PowerMode;

/** @property WpunitTester $tester */
class SystemDiscoveryTest extends WPTestCase
{
    private Simulation $sim;
    private int $nodeId;

    public function test_late_arrival_can_share_a_partly_mined_find_and_skip_spent_supply(): void
    {
        $repo = helm(DiscoveryRepository::class);
        $node = $this->nodeId;
        for ($i = 1; $i <= 50; $i++) {
            helm(DiscoveryService::class)->record(1, $node, new DepositCandidate("old-{$i}", ResourceType::CopperOre, 50));
            $repo->setRemainingUnits($node, "old-{$i}", $i <= 45 ? 0 : 7);
        }
        $this->assertCount(5, $repo->availableKeys(2, $node, SearchKind::Resources));
        $pilot = $this->sim->createShipAtNode('New arrival', 2, $node);
        $scan = $this->queue($pilot, ActionType::Survey, ['focus' => 'system']);
        $this->sim->runFor(3 * 3600);
        $this->assertSame(ActionStatus::Running, $scan->status);
        $find = $scan->result['discoveries'][0];
        $this->assertContains($find['key'], ['old-46', 'old-47', 'old-48', 'old-49', 'old-50']);
        $this->assertSame(7, $find['details']['remaining_units']);
        $this->sim->stop($scan->id);
        $this->runAction($pilot, ActionType::Mine, ['discovery_key' => $find['key']]);
        $this->assertArrayNotHasKey('last_observed_units', $repo->knownByKey(1, $node, $find['key'])->details);
        $this->assertSame(0, $repo->knownByKey(2, $node, $find['key'])->details['last_observed_units']);
        $this->assertSame(7, $repo->known(2, $node)[0]->details['remaining_units']);
        $this->assertSame([], $repo->known(3, $node));
        foreach ($repo->availableKeys(3, $node, SearchKind::Resources) as $key) {
            $repo->setRemainingUnits($node, $key, 0);
        }
        $third = $this->sim->createShipAtNode('After depletion', 3, $node);
        $fresh = $this->queue($third, ActionType::Survey, ['focus' => 'system']);
        $this->sim->runFor(3 * 3600);
        $this->assertStringStartsWith('v1:deposit:', $fresh->result['discoveries'][0]['key']);
        $this->assertSame(0, $repo->deposit($node, $find['key'])['remaining_units']);
    }

    /** @dataProvider sharedDeposits */
    public function test_returning_pilot_keeps_their_reading_after_another_ship_mines(bool $generated): void
    {
        $repo = helm(DiscoveryRepository::class);
        $home = $this->nodeId;
        $away = $this->tester->haveSimulationNode(1.0)->id;
        // In this Sol seed pilots 7 and 8 select the shared deposit when one is available.
        $visitor = $this->sim->createShipAtNode('Elias', 7, $home);
        $miner = $this->sim->createShipAtNode('Mira', 8, $home);
        $edge = helm(EdgeRepository::class)->create($home, $away, 1.0);
        helm(UserEdgeRepository::class)->upsert($visitor->getOwnerId(), $edge->id);
        if (!$generated) {
            $repo->ensureDeposit($home, 'shared-ore', ResourceType::IronOre->value, 100);
        }

        $scans = [];
        foreach ([$visitor, $miner] as $ship) {
            $this->assertSame([], $this->sim->knownDiscoveries($ship->getId()));
            $scan = $this->queue($ship, ActionType::Survey, ['focus' => 'system']);
            $this->sim->runFor(3 * HOUR_IN_SECONDS);
            $scans[] = $this->sim->stop($scan->id);
        }
        $original = $this->sim->knownDiscoveries($visitor->getId())[0];
        $key = $original['key'];
        $units = $original['details']['remaining_units'];
        $this->assertSame($key, $this->sim->knownDiscoveries($miner->getId())[0]['key']);
        if ($generated) {
            $this->assertStringStartsWith('v1:deposit:', $key);
            $this->assertGreaterThan(30, $units);
        } else {
            $this->assertSame('shared-ore', $key);
            $this->assertSame(100, $units);
        }

        $this->jump($visitor, $home, $away, $edge->id);
        $mine = $this->queue($miner, ActionType::Mine, ['discovery_key' => $key]);
        $this->sim->runFor(3 * MINUTE_IN_SECONDS);
        $this->sim->stop($mine->id);
        $this->assertSame($units - 30, $repo->deposit($home, $key)['remaining_units']);
        $reading = $repo->knownByKey($miner->getOwnerId(), $home, $key);
        $this->assertSame($units - 30, $reading->details['last_observed_units']);
        $this->assertSame($original, $repo->knownByKey($visitor->getOwnerId(), $home, $key)->toArray());

        $this->jump($visitor, $away, $home, $edge->id);
        $this->assertSame([$original], $this->sim->knownDiscoveries($visitor->getId()));
        $this->runAction($miner, ActionType::Mine, ['discovery_key' => $key]);
        $this->assertSame(0, $repo->deposit($home, $key)['remaining_units']);
        $final = $repo->knownByKey($miner->getOwnerId(), $home, $key);
        $this->assertSame(0, $final->details['last_observed_units']);
        $this->assertGreaterThan($reading->lastObservedAt, $final->lastObservedAt);
        $this->assertSame([$original], $this->sim->knownDiscoveries($visitor->getId()));
        $this->assertSame([], $repo->known(9, $home));
        foreach ($scans as $scan) {
            $find = $this->sim->findAction($scan->id)->result['discoveries'][0];
            $this->assertSame($units, $find['details']['remaining_units']);
            $this->assertArrayNotHasKey('last_observed_units', $find['details']);
        }
    }

    public static function sharedDeposits(): array
    {
        return ['controlled 100 units' => [false], 'generated deposit' => [true]];
    }

    private function jump(Ship $ship, int $from, int $to, int $edge): void
    {
        $jump = $this->sim->dispatch($ship->getId(), ActionType::Jump, [
            'from_node_id' => $from, 'target_node_id' => $to, 'route' => [$edge],
        ]);
        $this->sim->advanceUntilIdle();
        $this->assertSame(ActionStatus::Fulfilled, $jump->status);
    }

    public function test_repeated_scanning_keeps_finding_new_targets_after_a_recharge(): void
    {
        $ship = $this->sim->createShipAtNode('Long study', 1, $this->nodeId);
        $repo = helm(DiscoveryRepository::class);
        $keys = [];
        $base = null;
        for ($charge = 0; $charge < 4; $charge++) {
            $scan = $this->queue($ship, ActionType::Survey, ['focus' => 'system']);
            $base ??= $scan->result['power_per_hour'];
            $this->sim->advanceUntilIdle();
            $this->assertSame(ActionStatus::Partial, $scan->status);
            $this->assertSame('power_depleted', $scan->result['stop_reason']);
            $this->assertLessThanOrEqual(2 * $base, $scan->result['power_per_hour']);
            foreach ($scan->result['discoveries'] as $find) {
                $this->assertArrayNotHasKey($find['key'], $keys);
                $keys[$find['key']] = $find['kind'];
            }
            $this->sim->runFor(86400);
            $this->assertNull($ship->getState()->current_action_id);
        }
        $this->assertGreaterThan(2, array_count_values($keys)['deposit']);
        $this->assertContains('wreck', $keys);
        $this->assertCount(count($keys), $repo->known(1, $this->nodeId));
        $this->assertSame([], $repo->known(2, $this->nodeId));
    }

    public function test_survey_reports_rings_and_orbits_without_revealing_body_resources(): void
    {
        $ship = $this->sim->createShipAtNode('Surveyor', 1, $this->nodeId);
        helm(DiscoveryRepository::class)->addScanWork(1, $this->nodeId, 'survey', 20.0);
        $action = $this->runAction($ship, ActionType::Survey);
        $observations = array_column($action->result['discoveries'], null, 'key');
        $this->assertSame([
            'key' => 'v1:planet:SOL_SATURN',
            'kind' => 'planet',
            'label' => 'Planet 6',
            'details' => ['type' => 'gas-giant', 'orbit_au' => 9.537, 'ringed' => 1],
        ], $observations['v1:planet:SOL_SATURN']);
        $this->assertArrayNotHasKey('ringed', $observations['v1:planet:SOL_JUPITER']['details']);
        $this->assertSame([
            'key' => 'v1:belt:SOL_BELT_MAIN',
            'kind' => 'belt',
            'label' => 'Asteroid belt 1',
            'details' => ['type' => 'rocky', 'inner_au' => 2.1, 'outer_au' => 3.3],
        ], $observations['v1:belt:SOL_BELT_MAIN']);
    }

    public function set_up(): void
    {
        parent::set_up();
        $this->sim = $this->tester->haveSimulation('system-discovery-review');
        $this->nodeId = $this->tester->haveSimulationNode(0.0)->id;
        $this->sim->setSystem($this->nodeId, new Star('SOL', 'Sol', 'G2V', 0.0, 0.0, 0.0));
    }

    public function test_detached_environment_does_not_replace_live_bindings_or_query_game_tables(): void
    {
        $activeRepository = helm(DiscoveryRepository::class);
        $queries = [];
        $record = static function (string $sql) use (&$queries): string {
            if (
                preg_match('/\\b(?:FROM|INTO|UPDATE|JOIN)\\s+`?(?:wp_|test_)?helm_/i', $sql)
                || preg_match('/^\\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE)\\b/i', $sql)
            ) {
                $queries[] = $sql;
            }
            return $sql;
        };
        add_filter('query', $record);
        try {
            $container = Environment::create('detached-discovery');
            $nodes = $container->get(NodeRepository::class);
            $node = $nodes->create(0.0, 0.0, 0.0, NodeType::System);
            $sim = $container->get(Simulation::class);
            $ship = $sim->createShipAtNode('Detached', 1, $node->id);
            $container->get(DiscoveryRepository::class)->addScanWork(1, $node->id, 'salvage', 20.0);
            $action = $sim->dispatch($ship->getId(), ActionType::Survey, ['node_id' => $node->id, 'focus' => 'system']);
            $sim->runFor(300);
            $sim->stop($action->id);
            $action = $sim->dispatch($ship->getId(), ActionType::Salvage, ['node_id' => $node->id, 'discovery_key' => $action->result['discoveries'][0]['key']]);
            $sim->advanceUntilIdle();
            $this->assertCount(1, $action->result['items']);
            $this->assertSame($activeRepository, helm(DiscoveryRepository::class));
            $this->assertNotSame($activeRepository, $container->get(DiscoveryRepository::class));
            $this->assertSame([], $queries);
        } finally {
            remove_filter('query', $record);
        }
    }

    public function test_catalog_uses_the_same_generator_without_wordpress_system_posts(): void
    {
        $catalog = helm(SystemCatalog::class);
        $this->assertInstanceOf(MemorySystemCatalog::class, $catalog);
        $star = new Star('SIM_REVIEW', 'Review system', 'M3V', 1.0, 0.0, 0.0);
        $catalog->setSystem($this->nodeId, $star);
        $this->assertEquals(helm(CandidateGenerator::class)->generate($star, 'system-discovery-review'), $catalog->candidates($this->nodeId));
    }

    public function test_indexed_finds_support_recovery_without_changing_structural_coverage(): void
    {
        $catalog = helm(SystemCatalog::class);
        $discoveries = helm(DiscoveryService::class);
        $repository = helm(DiscoveryRepository::class);
        $before = $catalog->candidates($this->nodeId);
        $coverage = $discoveries->surveyCoverage(1, $this->nodeId)->progress();
        $this->assertGreaterThan(0, $coverage['survey_total']);
        $this->assertFalse($discoveries->surveyCoverage(1, $this->nodeId)->complete());

        $ores = [];
        $modules = [];
        // These positions cover all three ores and all three sensors in this Sol fixture.
        foreach ([1, 5, 6] as $index) {
            $ship = $this->sim->createShipAtNode('Recovery ' . $index, 1, $this->nodeId);
            $deposit = $catalog->focusedCandidate($this->nodeId, SearchKind::Resources, $index);
            $wreck = $catalog->focusedCandidate($this->nodeId, SearchKind::Salvage, $index);
            helm(Transactions::class)->run(function () use ($repository, $discoveries, $deposit, $wreck): void {
                $repository->lockSystem($this->nodeId);
                $ore = $discoveries->record(1, $this->nodeId, $deposit);
                $derelict = $discoveries->record(1, $this->nodeId, $wreck);
                $this->assertSame(['resource', 'initial_units', 'remaining_units'], array_keys($ore->details));
                $this->assertSame(['ship_id', 'status', 'module'], array_keys($derelict->details));
            });

            $mine = $this->runAction($ship, ActionType::Mine, ['discovery_key' => $deposit->key]);
            $this->assertSame($deposit->resource->value, $mine->result['resource']);
            $this->assertSame($deposit->initialUnits, $mine->result['quantity']);
            $ores[] = $mine->result['resource'];

            $salvage = $this->runAction($ship, ActionType::Salvage, ['discovery_key' => $wreck->key]);
            $this->assertCount(1, $salvage->result['items']);
            $item = helm(InventoryRepository::class)->find($salvage->result['items'][0]['inventory_id']);
            $this->assertSame(1, $item->user_id);
            $this->assertSame($ship->getId(), $item->location_id);
            $module = helm(ProductRepository::class)->find($item->product_id)->slug;
            $this->assertSame($wreck->moduleSlug, $module);
            $modules[] = $module;
        }

        $this->assertCount(3, array_unique($ores));
        $this->assertCount(3, array_unique($modules));
        $this->assertEquals($before, $catalog->candidates($this->nodeId));
        $this->assertSame($coverage, $discoveries->surveyCoverage(1, $this->nodeId)->progress());
        $this->assertFalse($discoveries->surveyCoverage(1, $this->nodeId)->complete());
        $this->assertSame([], $repository->known(2, $this->nodeId));
    }

    public function test_survey_waits_for_its_checkpoint_and_reveals_only_private_facts(): void
    {
        $ship = $this->sim->createShipAtNode('Surveyor', 1, $this->nodeId);
        $action = $this->queue($ship, ActionType::Survey);
        $this->assertSame([], helm(DiscoveryRepository::class)->known(1, $this->nodeId));
        $this->assertSame(0, $this->sim->advance(299)->processed);
        $this->assertSame(ActionStatus::Pending, $action->status);
        $this->sim->advance(1);
        $this->assertSame(ActionStatus::Running, $action->status);
        $this->assertSame([], $action->result['discoveries']);
        $this->sim->runFor(3600);
        $this->assertNotEmpty(helm(DiscoveryRepository::class)->known(1, $this->nodeId));
        $this->assertSame([], helm(DiscoveryRepository::class)->known(2, $this->nodeId));
        $this->assertArrayNotHasKey('scan_work', $action->result['discoveries'][0]);
        $this->sim->stop($action->id);
    }

    public function test_one_ordered_candidate_list_per_survey_checkpoint(): void
    {
        $container = Environment::create('survey-generation');
        $node = $container->get(NodeRepository::class)->create(0, 0, 0, NodeType::System);
        $bodies = helm(SystemCatalog::class)->candidates($this->nodeId);
        $this->assertGreaterThan(1, count($bodies));
        $calls = 0;
        $catalog = $this->createMock(SystemCatalog::class);
        $catalog->method('star')->willReturn(new Star('SOL', 'Sol', 'G2V', 0.0, 0.0, 0.0));
        $catalog->method('candidates')->willReturnCallback(static function () use (&$calls, $bodies): array {
            $calls++;
            return $bodies;
        });
        $container->singleton(SystemCatalog::class, $catalog);
        $sim = $container->get(Simulation::class);
        $ship = $sim->createShipAtNode('Surveyor', 1, $node->id);
        $action = $sim->dispatch($ship->getId(), ActionType::Survey, ['node_id' => $node->id]);
        $this->assertSame(1, $calls);
        $sim->runFor(300);
        $this->assertSame(2, $calls);
        $this->assertSame([], $action->result['discoveries']);
        $container->get(DiscoveryRepository::class)->addScanWork(1, $node->id, 'survey', 20.0);
        $sim->runFor(300);
        $this->assertSame(3, $calls);
        $this->assertSame(array_column($bodies, 'key'), array_column($action->result['discoveries'], 'key'));
        $this->assertSame(count($bodies), $action->result['survey_discovered']);
        $this->assertSame(ActionStatus::Fulfilled, $action->status);
    }

    public function test_survey_coverage_counts_only_current_structure_known_by_the_pilot(): void
    {
        $ship = $this->sim->createShipAtNode('Coverage', 1, $this->nodeId);
        $catalog = helm(SystemCatalog::class)->candidates($this->nodeId);
        $structure = array_values(array_filter($catalog, static fn ($candidate): bool => $candidate instanceof SurveyCandidate));
        $repository = helm(DiscoveryRepository::class);
        $repository->remember(1, $this->nodeId, $structure[0]->toObservation(Date::now()));
        $repository->remember(1, $this->nodeId, new Observation('old:planet', DiscoveryKind::Planet, 'Historical', [], Date::now()));
        $action = $this->queue($ship, ActionType::Survey);
        $this->assertSame(1, $action->result['survey_discovered']);
        $this->assertSame(count($structure), $action->result['survey_total']);
        $this->assertSame([], $action->result['discoveries']);
        $this->assertSame(0, helm(DiscoveryService::class)->surveyCoverage(2, $this->nodeId)->progress()['survey_discovered']);
        $repository->addScanWork(1, $this->nodeId, 'survey', 20.0);
        $this->sim->runFor(300);
        $this->assertSame($action->result['survey_total'], $action->result['survey_discovered']);
        $this->assertTrue($action->result['survey_complete']);
    }

    public function test_two_ships_of_one_pilot_advance_knowledge_without_duplicate_discoveries(): void
    {
        $a = $this->sim->createShipAtNode('First surveyor', 1, $this->nodeId);
        $b = $this->sim->createShipAtNode('Second surveyor', 1, $this->nodeId);
        $first = $this->queue($a, ActionType::Survey);
        $second = $this->queue($b, ActionType::Survey);
        $this->sim->advanceUntilIdle();
        $keys = [...array_column($first->result['discoveries'], 'key'), ...array_column($second->result['discoveries'], 'key')];
        $this->assertSame(count($keys), count(array_unique($keys)));
        $this->assertCount(count($keys), helm(DiscoveryRepository::class)->known(1, $this->nodeId));
    }

    public function test_historical_records_do_not_make_a_new_survey_look_complete(): void
    {
        $ship = $this->sim->createShipAtNode('Historical records', 1, $this->nodeId);
        for ($i = 0; $i < 30; $i++) {
            helm(DiscoveryRepository::class)->remember(1, $this->nodeId, new Observation('historical:' . $i, DiscoveryKind::Planet, 'Old observation', [], Date::now()));
        }
        $first = $this->runAction($ship, ActionType::Survey);
        $this->assertSame([], $first->result['discoveries']);
        $this->surveyAll($ship);
    }

    public function test_endurance_sustains_both_searches_until_the_pilot_changes_mode(): void
    {
        $ship = $this->sim->createShipAtNode('Salvager', 1, $this->nodeId);
        $this->sim->fit($ship->getId(), 'core', 'epoch_e');
        $this->sim->fit($ship->getId(), 'sensor', 'acu_mk1');
        $ship->getState()->power_mode = PowerMode::Efficiency;
        $scan = $this->queue($ship, ActionType::Survey, ['focus' => 'system']);
        $this->assertTrue($scan->result['sustained']);
        $this->assertArrayNotHasKey('endurance_seconds', $scan->result);
        $startRate = $scan->result['salvage_rate'];

        $this->sim->runFor(3 * DAY_IN_SECONDS);
        $result = $scan->result;
        $this->assertSame(ActionStatus::Running, $scan->status);
        $this->assertGreaterThan(24.0, $result['survey_work']);
        $this->assertLessThan($startRate, $result['salvage_rate']);
        $this->assertEqualsWithDelta($result['survey_work'] * 3.5, $result['salvage_work'], 1e-8);
        $this->assertEqualsWithDelta($result['survey_work'] * 0.7, $result['resource_work'], 1e-8);
        $this->assertContains('wreck', array_column($result['discoveries'], 'kind'));
        $this->assertContains('deposit', array_column($result['discoveries'], 'kind'));
        $this->assertSame(2.5, $result['power_per_hour']);
        $this->assertSame(100.0, $this->sim->getShip($ship->getId())->power()->getCurrentPower());

        $ship->getState()->power_mode = PowerMode::Normal;
        $this->sim->runFor(300);
        $this->assertFalse($scan->result['sustained']);
        $this->assertEqualsWithDelta($result['salvage_work'] + $result['salvage_rate'] / 12, $scan->result['salvage_work'], 1e-8);
        $this->sim->advanceUntilIdle();
        $this->assertSame('power_depleted', $scan->result['stop_reason']);
    }

    public function test_scan_endurance_matches_depletion_including_the_partial_last_check(): void
    {
        $ship = $this->sim->createShipAtNode('Explorer', 1, $this->nodeId);
        $scan = $this->queue($ship, ActionType::Survey, ['focus' => 'system']);
        $start = Date::now()->getTimestamp();
        $estimate = $scan->result['endurance_seconds'];
        $this->sim->runFor(3600);
        $this->assertEqualsWithDelta($estimate - 3600, $scan->result['endurance_seconds'], 1);
        $this->sim->advanceUntilIdle();
        $this->assertSame('power_depleted', $scan->result['stop_reason']);
        $this->assertEqualsWithDelta($estimate, $scan->deferred_until->getTimestamp() - $start, 1);
    }

    public function test_advance_until_idle_can_finish_a_scan_immediately_after_leaving_efficiency_mode(): void
    {
        $ship = $this->sim->createShipAtNode('Prospector', 1, $this->nodeId);
        $this->sim->fit($ship->getId(), 'core', 'epoch_e');
        $ship->getState()->power_mode = PowerMode::Efficiency;
        $scan = $this->queue($ship, ActionType::Survey, ['focus' => 'system']);
        $this->assertTrue($scan->result['sustained']);

        $ship->getState()->power_mode = PowerMode::Normal;
        $this->sim->advanceUntilIdle();

        $this->assertSame(ActionStatus::Partial, $scan->status);
        $this->assertSame('power_depleted', $scan->result['stop_reason']);
    }

    public function test_sustained_scan_requires_a_simulation_horizon(): void
    {
        $ship = $this->sim->createShipAtNode('Prospector', 1, $this->nodeId);
        $this->sim->fit($ship->getId(), 'core', 'epoch_e');
        $ship->getState()->power_mode = PowerMode::Efficiency;
        $this->queue($ship, ActionType::Survey, ['focus' => 'system']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Use runFor()');
        $this->sim->advanceUntilIdle();
    }

    public function test_rapid_increases_deep_scan_draw_without_changing_structural_surveys(): void
    {
        $ship = $this->sim->createShipAtNode('Rapid', 1, $this->nodeId);
        $this->sim->fit($ship->getId(), 'core', 'epoch_r');
        $this->sim->fit($ship->getId(), 'sensor', 'acu_mk1');
        $ship = $this->sim->getShip($ship->getId());
        $rules = new ScanRules();
        $fresh = $rules->quote($ship, ScanFocus::System);
        $deep = $rules->quote($ship, ScanFocus::System, 48);
        $survey = $rules->quote($ship, ScanFocus::Survey, 24);
        $this->assertFalse($fresh['sustained']);
        $this->assertEqualsWithDelta(3.85, $fresh['salvage_rate'], 1e-9);
        $this->assertEqualsWithDelta(2.5 * $fresh['power_per_hour'], $deep['power_per_hour'], 1e-9);
        $this->assertEqualsWithDelta(2 * $fresh['power_per_hour'], $survey['power_per_hour'], 1e-9);
    }

    public function test_sparse_system_rewards_salvage_specialization_and_retains_unfinished_searches(): void
    {
        // Sparse in both searches. Give each sensor the same pilot and an untouched Sol.
        $wrecks = [];
        foreach (['vrs_mk1', 'acu_mk1'] as $sensor) {
            $sim = $this->tester->haveSimulation('scan-20-2');
            $node = $this->tester->haveSimulationNode(0.0)->id;
            $sim->setSystem($node, new Star('SOL', 'Sol', 'G2V', 0.0, 0.0, 0.0));
            $ship = $sim->createShipAtNode('Explorer', 1, $node);
            $sim->fit($ship->getId(), 'sensor', $sensor);
            for ($day = 1; $day <= 3; $day++) {
                $scan = $sim->dispatch($ship->getId(), ActionType::Survey, ['node_id' => $node, 'focus' => 'system']);
                $sim->runFor(DAY_IN_SECONDS);
                $this->assertSame('power_depleted', $scan->result['stop_reason']);
                $counts = array_count_values(array_column($sim->knownDiscoveries($ship->getId()), 'kind'));
                $this->assertArrayHasKey('deposit', $counts);
                $wrecks[$sensor][$day] = $counts['wreck'] ?? 0;
            }
        }

        $this->assertSame(0, $wrecks['vrs_mk1'][1]);
        $this->assertGreaterThan(0, $wrecks['vrs_mk1'][2]);
        $this->assertGreaterThan(0, $wrecks['acu_mk1'][1]);
        $this->assertGreaterThan($wrecks['vrs_mk1'][3], $wrecks['acu_mk1'][3]);
    }

    public function test_each_focus_has_a_different_winning_module_in_actual_actions(): void
    {
        $times = [];
        foreach (['survey' => 'planet', 'resources' => 'deposit', 'salvage' => 'wreck'] as $focus => $kind) {
            foreach (['acu_mk1', 'vrs_mk1', 'dsc_mk1'] as $index => $sensor) {
                $ship = $this->sim->createShipAtNode($sensor, 100 + count($times) * 10 + $index, $this->nodeId);
                $this->sim->fit($ship->getId(), 'sensor', $sensor);
                $action = $this->queue($ship, ActionType::Survey, ['focus' => $focus === 'survey' ? 'survey' : 'system']);
                $seconds = 0;
                while (!in_array($kind, array_column($action->result['discoveries'], 'kind'), true) && $seconds < 86400) {
                    $this->sim->runFor(300);
                    $seconds += 300;
                }
                $this->assertNotEmpty($action->result['discoveries']);
                $this->assertContains($kind, array_column($action->result['discoveries'], 'kind'));
                $times[$focus][$sensor] = $seconds;
                $this->sim->stop($action->id);
            }
        }
        $this->assertLessThan($times['survey']['acu_mk1'], $times['survey']['vrs_mk1']);
        $this->assertLessThan($times['survey']['dsc_mk1'], $times['survey']['vrs_mk1']);
        $this->assertLessThan($times['resources']['vrs_mk1'], $times['resources']['dsc_mk1']);
        $this->assertLessThan($times['resources']['acu_mk1'], $times['resources']['dsc_mk1']);
        $this->assertLessThan($times['salvage']['dsc_mk1'], $times['salvage']['acu_mk1']);
        $this->assertLessThan($times['salvage']['vrs_mk1'], $times['salvage']['acu_mk1']);
    }

    public function test_two_pilots_compete_for_the_same_final_units_and_module(): void
    {
        $a = $this->sim->createShipAtNode('A', 1, $this->nodeId);
        $b = $this->sim->createShipAtNode('B', 2, $this->nodeId);
        $this->surveyAll($a);
        $this->surveyAll($b);
        $repository = helm(DiscoveryRepository::class);
        $repository->setRemainingUnits($this->nodeId, 'v1:deposit:1', 3);
        $mineA = $this->queue($a, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
        $mineB = $this->queue($b, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
        $this->assertSame(2, $this->sim->advanceUntilIdle()->processed);
        $this->assertSame(3, $mineA->result['quantity'] + $mineB->result['quantity']);
        $this->assertSame(0, $repository->deposit($this->nodeId, 'v1:deposit:1')['remaining_units']);
        $wreckId = $repository->wreck($this->nodeId, 'v1:wreck:1')['ship_post_id'];
        $inventory = helm(InventoryRepository::class);
        $before = $inventory->findAtLocation(0, LocationType::Ship, $wreckId)[0];
        $salvageA = $this->queue($a, ActionType::Salvage, ['discovery_key' => 'v1:wreck:1']);
        $salvageB = $this->queue($b, ActionType::Salvage, ['discovery_key' => 'v1:wreck:1']);
        $this->sim->advanceUntilIdle();
        $items = [...$salvageA->result['items'], ...$salvageB->result['items']];
        $this->assertCount(1, $items);
        $this->assertSame($before->id, $items[0]['inventory_id']);
        $after = $inventory->find($before->id);
        $this->assertSame($before->life, $after->life);
        $this->assertSame($before->usage_count, $after->usage_count);
        $this->assertFalse($inventory->transfer($before, 999, LocationType::Ship, 999));
        $this->assertSame($after->location_id, $inventory->find($before->id)->location_id);
        $this->assertSame($before->product_id, $after->product_id);
        $this->assertSame($before->created_at, $after->created_at);
        $this->assertSame('stripped', $repository->wreck($this->nodeId, 'v1:wreck:1')['status']);
        $this->assertSame(0, $this->sim->processReady()->processed);
        $this->expectException(ActionException::class);
        helm(ActionResolver::class)->resolve($salvageA->id);
    }

    public function test_multiple_components_remain_salvageable_until_all_are_transferred(): void
    {
        $ship = $this->sim->createShipAtNode('Salvager', 1, $this->nodeId);
        $this->surveyAll($ship);
        $repo = helm(DiscoveryRepository::class);
        $wreckId = $repo->wreck($this->nodeId, 'v1:wreck:1')['ship_post_id'];
        $product = helm(ProductRepository::class)->findBySlug('acu_mk1');
        $inventory = helm(InventoryRepository::class);
        $inventory->insert(new Item(['user_id' => 0, 'product_id' => $product->id, 'location_type' => LocationType::Ship, 'location_id' => $wreckId, 'slot' => null]));
        $action = $this->queue($ship, ActionType::Salvage, ['discovery_key' => 'v1:wreck:1']);
        $this->sim->runFor(60);
        $this->assertSame(ActionStatus::Running, $action->status);
        $this->assertCount(1, $action->result['items']);
        $this->assertSame('salvageable', $repo->wreck($this->nodeId, 'v1:wreck:1')['status']);
        $this->sim->runFor(60);
        $this->assertCount(2, $action->result['items']);
        $this->assertSame('target_exhausted', $action->result['stop_reason']);
        $this->assertSame('stripped', $repo->wreck($this->nodeId, 'v1:wreck:1')['status']);
        $this->assertCount(2, $inventory->findAllCargoAtLocation(1, LocationType::Ship, $ship->getId()));
        $this->assertSame([], $ship->cargo()->all());
    }

    public function test_full_cargo_stops_without_consuming_the_reward_and_can_be_retried(): void
    {
        $ship = $this->sim->createShipAtNode('Full hold', 1, $this->nodeId);
        $this->surveyAll($ship);
        $ship->cargo()->add('iron_ore', 100000);
        $action = $this->queue($ship, ActionType::Salvage, ['discovery_key' => 'v1:wreck:1']);
        $this->assertSame(0, $this->sim->advanceUntilIdle()->failed);
        $this->assertSame(ActionStatus::Partial, $action->status);
        $this->assertSame('cargo_full', $action->result['stop_reason']);
        $this->assertSame('salvageable', helm(DiscoveryRepository::class)->wreck($this->nodeId, 'v1:wreck:1')['status']);
        $ship->cargo()->remove('iron_ore', 100000);
        $this->assertCount(1, $this->runAction($ship, ActionType::Salvage, ['discovery_key' => 'v1:wreck:1'])->result['items']);
    }

    public function test_rescanning_does_not_refill_or_recreate_rewards(): void
    {
        $ship = $this->sim->createShipAtNode('Repeat survey', 1, $this->nodeId);
        $this->surveyAll($ship);
        $repo = helm(DiscoveryRepository::class);
        $repo->setRemainingUnits($this->nodeId, 'v1:deposit:1', 0);
        $this->runAction($ship, ActionType::Salvage, ['discovery_key' => 'v1:wreck:1']);
        $repeat = $this->runAction($ship, ActionType::Survey, ['focus' => 'system']);
        $this->assertSame([], $repeat->result['discoveries']);
        $this->assertSame(0, $repo->deposit($this->nodeId, 'v1:deposit:1')['remaining_units']);
        $this->assertSalvageRejectedWithoutCharge($ship);
    }

    public function test_busy_ship_unknown_discovery_wrong_node_and_extra_params_are_rejected(): void
    {
        $ship = $this->sim->createShipAtNode('Validation', 1, $this->nodeId);
        foreach (
            [
            [ActionType::Survey, ['node_id' => $this->nodeId + 1]],
            [ActionType::Survey, ['node_id' => $this->nodeId, 'extra' => true]],
            [ActionType::Survey, ['node_id' => $this->nodeId, 'focus' => 'mine']],
            [ActionType::Survey, ['node_id' => $this->nodeId, 'focus' => []]],
            [ActionType::Mine, ['node_id' => $this->nodeId, 'discovery_key' => 'v1:deposit:1']],
            ] as [$type, $params]
        ) {
            try {
                $this->sim->dispatch($ship->getId(), $type, $params);
                $this->fail('Invalid action accepted.');
            } catch (ActionException $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
        $this->queue($ship, ActionType::Survey);
        $this->expectException(ActionException::class);
        $this->queue($ship, ActionType::Survey);
    }

    public function test_rejected_busy_submission_does_not_charge_the_memory_backed_ship_again(): void
    {
        $ship = $this->sim->createShipAtNode('Busy power', 1, $this->nodeId);
        $this->queue($ship, ActionType::Survey);
        $before = $ship->power()->getCurrentPower();
        try {
            $this->queue($ship, ActionType::Survey);
            $this->fail('Busy submission accepted.');
        } catch (ActionException $error) {
            $this->assertSame(ErrorCode::ActionInProgress, $error->errorCode);
        }
        $this->assertEqualsWithDelta($before, $ship->power()->getCurrentPower(), 0.000001);
    }

    public function test_moved_derelicts_are_not_recovered_from_stale_observations(): void
    {
        $ship = $this->sim->createShipAtNode('Stale wreck position', 1, $this->nodeId);
        $this->surveyAll($ship);
        $wreck = helm(DiscoveryRepository::class)->wreck($this->nodeId, 'v1:wreck:1');
        $state = helm(ShipStateRepository::class)->find($wreck['ship_post_id']);
        $state->node_id = $this->tester->haveSimulationNode(1.0)->id;
        $this->assertSalvageRejectedWithoutCharge($ship);
        $this->assertCount(1, helm(InventoryRepository::class)->findAtLocation(0, LocationType::Ship, $wreck['ship_post_id']));
    }

    public function test_empty_wreck_rejects_salvage_even_if_still_marked_salvageable(): void
    {
        $ship = $this->sim->createShipAtNode('Empty wreck', 1, $this->nodeId);
        $this->surveyAll($ship);
        $wreck = helm(DiscoveryRepository::class)->wreck($this->nodeId, 'v1:wreck:1');
        $inventory = helm(InventoryRepository::class);
        $module = $inventory->findAtLocation(0, LocationType::Ship, $wreck['ship_post_id'])[0];
        $this->assertTrue($inventory->delete($module->id));
        $this->assertSalvageRejectedWithoutCharge($ship);
    }

    private function assertSalvageRejectedWithoutCharge(Ship $ship): void
    {
        $before = $this->sim->getShip($ship->getId())->getState()->toArray();
        try {
            $this->queue($ship, ActionType::Salvage, ['discovery_key' => 'v1:wreck:1']);
            $this->fail('Unavailable wreck accepted.');
        } catch (ActionException $error) {
            $this->assertSame(ErrorCode::NavigationInvalidTarget, $error->errorCode);
        }
        $this->assertEquals($before, $this->sim->getShip($ship->getId())->getState()->toArray());
    }

    public function test_ore_volume_and_loose_modules_share_the_same_cargo_capacity(): void
    {
        $ship = $this->sim->createShipAtNode('Capacity accounting', 1, $this->nodeId);
        $this->surveyAll($ship);
        $capacity = $ship->getLoadout()->cargoCapacity();
        $ship->cargo()->add('iron_ore', ($capacity - 10) * 10);
        $action = $this->runAction($ship, ActionType::Salvage, ['discovery_key' => 'v1:wreck:1']);
        $this->assertSame(ActionStatus::Partial, $action->status);
        $this->assertSame('cargo_full', $action->result['stop_reason']);
        $this->assertSame('salvageable', helm(DiscoveryRepository::class)->wreck($this->nodeId, 'v1:wreck:1')['status']);
    }

    public function test_low_power_rejects_launch_and_moving_the_ship_fails_completion(): void
    {
        $ship = $this->sim->createShipAtNode('Power and location', 1, $this->nodeId);
        $state = $ship->getState();
        $state->power_full_at = Date::addSeconds(Date::now(), 1000000);
        try {
            $this->queue($ship, ActionType::Survey);
            $this->fail('Insufficient power accepted.');
        } catch (ActionException $error) {
            $this->assertStringContainsString('Recharge', $error->getMessage());
        }
        $state->power_full_at = Date::now();
        $action = $this->queue($ship, ActionType::Survey);
        $state->node_id = $this->tester->haveSimulationNode(1.0)->id;
        $this->sim->advanceUntilIdle();
        $this->assertSame(ActionStatus::Failed, $action->status);
        $this->assertSame([], helm(DiscoveryRepository::class)->known(1, $this->nodeId));
    }

    public function test_waypoints_cannot_be_surveyed(): void
    {
        $nodeId = $this->tester->haveSimulationNode(1.0, 0.0, 0.0, NodeType::Waypoint)->id;
        $ship = $this->sim->createShipAtNode('Waypoint', 1, $nodeId);
        $this->expectException(ActionException::class);
        $this->sim->dispatch($ship->getId(), ActionType::Survey, ['node_id' => $nodeId]);
    }

    public function test_stopping_retains_work_and_restarting_preserves_the_ramped_draw(): void
    {
        $ship = $this->sim->createShipAtNode('Retained study', 1, $this->nodeId);
        $action = $this->queue($ship, ActionType::Survey, ['focus' => 'system']);
        $initialDraw = $action->result['power_per_hour'];
        $this->sim->runFor(3600);
        $work = $action->result['survey_work'];
        $draw = $action->result['power_per_hour'];
        $spent = $action->result['spent_power'];
        $this->sim->runFor(100);
        $this->sim->stop($action->id);
        $this->assertSame('player_stopped', $action->result['stop_reason']);
        $this->assertSame($spent, $action->result['spent_power']);
        $this->assertGreaterThan($initialDraw, $draw);
        $restart = $this->queue($ship, ActionType::Survey, ['focus' => 'system']);
        $this->assertEqualsWithDelta($work, $restart->result['survey_work'], 0.000001);
        $this->assertEqualsWithDelta($draw, $restart->result['power_per_hour'], 0.000001);
        $this->sim->stop($restart->id);
        $otherFocus = $this->queue($ship, ActionType::Survey);
        $this->assertSame(0.0, $otherFocus->result['survey_work']);
    }

    public function test_late_catchup_matches_incremental_processing_and_creates_no_empty_discovery_rows(): void
    {
        $a = $this->sim->createShipAtNode('Incremental', 1, $this->nodeId);
        $first = $this->queue($a, ActionType::Survey, ['focus' => 'system']);
        for ($i = 0; $i < 12; $i++) {
            $this->sim->runFor(300);
        }
        $powerAtStop = $this->sim->getShip($a->getId())->power()->getCurrentPower();
        $this->sim->stop($first->id);
        $b = $this->sim->createShipAtNode('Catchup', 2, $this->nodeId);
        $second = $this->queue($b, ActionType::Survey, ['focus' => 'system']);
        $this->sim->runFor(3600);
        $this->assertEqualsWithDelta($first->result['spent_power'], $second->result['spent_power'], 0.000001);
        $this->assertEqualsWithDelta($first->result['survey_work'], $second->result['survey_work'], 0.000001);
        $this->assertEqualsWithDelta($powerAtStop, $this->sim->getShip($b->getId())->power()->getCurrentPower(), 0.01);
        $this->assertSame([], $second->result['discoveries']);
        $this->assertSame([], helm(DiscoveryRepository::class)->known(2, $this->nodeId));
        $this->assertSame(12, $second->result['completed_cycles']);
        $this->assertSame(ActionStatus::Running, $second->status);
    }

    public function test_exhaustion_credits_only_sustainable_work_and_recharges_after_the_logical_stop(): void
    {
        $repo = helm(DiscoveryRepository::class);
        $repo->saveProgress(1, $this->nodeId, SearchKind::Resources, new SearchProgress(nextWork: 0.001));
        $ship = $this->sim->createShipAtNode('Small reserve', 1, $this->nodeId);
        $this->sim->fit($ship->getId(), 'sensor', 'acu_mk1');
        $ship = $this->sim->getShip($ship->getId());
        $ship->getState()->power_full_at = $ship->power()->calculatePowerFullAtForLevel(0.25);
        $action = $this->queue($ship, ActionType::Survey, ['focus' => 'system']);
        $start = Date::now();
        $this->sim->runFor(3600);
        $this->assertSame(ActionStatus::Partial, $action->status);
        $this->assertSame('power_depleted', $action->result['stop_reason']);
        $this->assertEquals([$action->deferred_until->setMicrosecond(0)], array_column($repo->known(1, $this->nodeId), 'discoveredAt'));
        $this->assertLessThan(0.2, $action->result['survey_work']);
        foreach (['resource', 'salvage'] as $study) {
            $hours = $action->result[$study . '_work'] / $action->result[$study . '_rate'];
            $this->assertEqualsWithDelta($action->result['survey_work'], $hours, 1e-9);
        }
        $this->assertGreaterThan(0.0, $action->result['survey_work']);
        $this->assertLessThan(Date::addSeconds($start, 900), $action->deferred_until);
        $this->assertGreaterThan(5.0, $this->sim->getShip($ship->getId())->power()->getCurrentPower());
        $this->assertNull($ship->getState()->current_action_id);
    }

    public function test_operating_mode_changes_apply_after_the_committed_interval(): void
    {
        $ship = $this->sim->createShipAtNode('Changing mode', 1, $this->nodeId);
        $action = $this->queue($ship, ActionType::Survey);
        $rate = $action->result['work_per_hour'];
        $ship->getState()->power_mode = PowerMode::Overdrive;
        $this->sim->runFor(300);
        $this->assertEqualsWithDelta($rate / 12, $action->result['survey_work'], 0.000001);
        $this->assertEqualsWithDelta($rate * 1.3, $action->result['work_per_hour'], 0.000001);
        $this->sim->runFor(300);
        $this->assertEqualsWithDelta(($rate + $rate * 1.3) / 12, $action->result['survey_work'], 0.000001);
    }

    public function test_long_scan_exhausts_reserves_without_losing_earned_discoveries(): void
    {
        $ship = $this->sim->createShipAtNode('Long scan', 1, $this->nodeId);
        $this->sim->fit($ship->getId(), 'sensor', 'acu_mk1');
        $action = $this->queue($ship, ActionType::Survey, ['focus' => 'system']);
        $this->sim->runFor(7 * 86400);
        $this->assertSame('power_depleted', $action->result['stop_reason']);
        $this->assertNotEmpty($action->result['discoveries']);
        $this->assertEquals(array_column($action->result['discoveries'], 'key'), array_column(helm(DiscoveryRepository::class)->known(1, $this->nodeId), 'key'));
        $this->assertSame(0, $this->sim->processReady()->processed);
    }

    public function test_separate_actions_capture_intent_once_and_reject_each_others_parameters(): void
    {
        $ship = $this->sim->createShipAtNode('Separate operations', 1, $this->nodeId);
        $scan = $this->queue($ship, ActionType::Survey);
        $this->assertSame('survey', $scan->params['focus']);
        $this->sim->stop($scan->id);
        $this->surveyAll($ship);

        $mine = $this->queue($ship, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
        $this->assertSame(10, $mine->params['quantity']);
        $intent = $mine->params;
        $this->sim->advanceUntilIdle();
        $this->assertSame($intent, $mine->params);
        $this->assertGreaterThan(10, $mine->result['quantity']);
        $this->assertSame('target_exhausted', $mine->result['stop_reason']);

        foreach (
            [
            [ActionType::Mine, ['discovery_key' => 'v1:deposit:1', 'focus' => 'system']],
            [ActionType::Salvage, ['discovery_key' => 'v1:wreck:1', 'quantity' => 1]],
            ] as [$type, $params]
        ) {
            try {
                $this->queue($ship, $type, $params);
                $this->fail('Parameters for another action were accepted.');
            } catch (ActionException $error) {
                $this->assertSame(ErrorCode::NavigationInvalidTarget, $error->errorCode);
            }
        }
        $salvage = $this->queue($ship, ActionType::Salvage, ['discovery_key' => 'v1:wreck:1']);
        $this->assertArrayNotHasKey('quantity', $salvage->params);
        $this->assertNotSame(ActionType::Mine->getHandlerClass(), ActionType::Salvage->getHandlerClass());
        $this->assertNotSame(ActionType::Mine->getResolverClass(), ActionType::Salvage->getResolverClass());
        $this->assertNotSame(ActionType::Mine->getValidatorClass(), ActionType::Salvage->getValidatorClass());
        $this->sim->advanceUntilIdle();
        $this->assertCount(1, $salvage->result['items']);
    }

    public function test_repeating_mining_rechecks_depletion_and_retains_prior_cycles(): void
    {
        $a = $this->sim->createShipAtNode('First miner', 1, $this->nodeId);
        $b = $this->sim->createShipAtNode('Second miner', 2, $this->nodeId);
        $this->surveyAll($a);
        $this->surveyAll($b);
        $repo = helm(DiscoveryRepository::class);
        $repo->setRemainingUnits($this->nodeId, 'v1:deposit:1', 25);
        $first = $this->queue($a, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
        $second = $this->queue($b, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
        $this->sim->runFor(59);
        $this->assertSame(25, $repo->deposit($this->nodeId, 'v1:deposit:1')['remaining_units']);
        $this->sim->runFor(1);
        $this->assertSame(10, $first->result['quantity']);
        $this->assertSame(10, $second->result['quantity']);
        $this->assertSame(ActionStatus::Running, $first->status);
        $this->assertSame(5, $repo->deposit($this->nodeId, 'v1:deposit:1')['remaining_units']);
        $this->sim->runFor(60);
        $this->assertSame(25, $first->result['quantity'] + $second->result['quantity']);
        foreach ([$first, $second] as $action) {
            $this->assertSame('target_exhausted', $action->result['stop_reason']);
            $this->assertSame(2, $action->result['completed_cycles']);
            $this->assertSame(4.0, $action->result['spent_power']);
            $this->assertNull($action->deferred_until);
        }
        $this->assertSame(0, $this->sim->advance(86400)->processed);
    }

    public function test_stopping_recovery_keeps_cargo_without_completing_the_next_cycle(): void
    {
        $ship = $this->sim->createShipAtNode('Stop miner', 1, $this->nodeId);
        $this->surveyAll($ship);
        $repo = helm(DiscoveryRepository::class);
        $repo->setRemainingUnits($this->nodeId, 'v1:deposit:1', 100);
        $action = $this->queue($ship, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
        $this->sim->runFor(90);
        $this->sim->stop($action->id);
        $this->assertSame('player_stopped', $action->result['stop_reason']);
        $this->assertSame(10, $action->result['quantity']);
        $this->assertSame(90, $repo->deposit($this->nodeId, 'v1:deposit:1')['remaining_units']);
        $this->assertSame(0, $this->sim->advance(86400)->processed);
    }

    public function test_recovery_stops_when_next_cycle_cannot_be_powered(): void
    {
        $ship = $this->sim->createShipAtNode('Low power miner', 1, $this->nodeId);
        $this->surveyAll($ship);
        $ship->getState()->power_full_at = $ship->power()->calculatePowerFullAtForLevel(2.1);
        $action = $this->queue($ship, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
        $this->sim->runFor(60);
        $this->assertSame('power_depleted', $action->result['stop_reason']);
        $this->assertSame(10, $action->result['quantity']);
        $this->assertSame(2.0, $action->result['spent_power']);
        $this->assertNull($action->deferred_until);
    }

    public function test_overdue_recovery_matches_on_time_power_and_rewards(): void
    {
        $a = $this->sim->createShipAtNode('Timely miner', 1, $this->nodeId);
        $b = $this->sim->createShipAtNode('Delayed miner', 2, $this->nodeId);
        $this->surveyAll($a);
        $this->surveyAll($b);
        $repo = helm(DiscoveryRepository::class);
        $repo->setRemainingUnits($this->nodeId, 'v1:deposit:1', 100);
        $a->getState()->power_full_at = $a->power()->calculatePowerFullAtForLevel(20.0);
        $b->getState()->power_full_at = $b->power()->calculatePowerFullAtForLevel(20.0);
        $start = Date::now();
        $first = $this->queue($a, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
        for ($i = 0; $i < 3; $i++) {
            $this->sim->runFor(60);
        }
        $power = $a->power()->getCurrentPower();
        $this->sim->stop($first->id);
        Date::setTestNow($start);
        $second = $this->queue($b, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
        $this->sim->runFor(180);
        $this->assertSame($first->result['quantity'], $second->result['quantity']);
        $this->assertSame($first->result['spent_power'], $second->result['spent_power']);
        $this->assertEqualsWithDelta($power, $b->power()->getCurrentPower(), 0.000001);
        $this->sim->stop($second->id);
    }

    /** @return array<string,array{bool}> */
    public static function recoveryModes(): array
    {
        return ['on time' => [false], 'late' => [true]];
    }

    /** @dataProvider recoveryModes */
    public function test_competing_salvagers_stop_after_last_item_without_losing_prior_items(bool $late): void
    {
        $a = $this->sim->createShipAtNode('First salvager', 1, $this->nodeId);
        $b = $this->sim->createShipAtNode('Second salvager', 2, $this->nodeId);
        $this->surveyAll($a);
        $this->surveyAll($b);
        $repo = helm(DiscoveryRepository::class);
        $wreckId = $repo->wreck($this->nodeId, 'v1:wreck:1')['ship_post_id'];
        $inventory = helm(InventoryRepository::class);
        $product = helm(ProductRepository::class)->findBySlug('acu_mk1');
        for ($i = 0; $i < 2; $i++) {
            $inventory->insert(new Item(['user_id' => 0, 'product_id' => $product->id, 'location_type' => LocationType::Ship, 'location_id' => $wreckId]));
        }
        $originalIds = array_map(static fn (Item $item): int => $item->id, $inventory->findAtLocation(0, LocationType::Ship, $wreckId));
        $first = $this->queue($a, ActionType::Salvage, ['discovery_key' => 'v1:wreck:1']);
        $second = $this->queue($b, ActionType::Salvage, ['discovery_key' => 'v1:wreck:1']);
        if (!$late) {
            $this->sim->runFor(60);
            $this->assertCount(1, $first->result['items']);
            $this->assertCount(1, $second->result['items']);
        }
        $this->sim->runFor($late ? 120 : 60);
        $this->assertSame([$originalIds[0], $originalIds[2]], array_column($first->result['items'], 'inventory_id'));
        $this->assertSame([$originalIds[1]], array_column($second->result['items'], 'inventory_id'));
        $awardedIds = array_column([...$first->result['items'], ...$second->result['items']], 'inventory_id');
        $this->assertEqualsCanonicalizing($originalIds, $awardedIds);
        foreach ([$first, $second] as $action) {
            $this->assertSame('target_exhausted', $action->result['stop_reason']);
            $this->assertEquals(6.0, $action->result['spent_power']);
            $this->assertNull($action->deferred_until);
        }
        $this->assertSame(0, $this->sim->advance(86400)->processed);
    }

    public function test_salvage_rechecks_wreck_position_after_a_successful_cycle(): void
    {
        $ship = $this->sim->createShipAtNode('Wreck moves', 1, $this->nodeId);
        $this->surveyAll($ship);
        $repo = helm(DiscoveryRepository::class);
        $wreckId = $repo->wreck($this->nodeId, 'v1:wreck:1')['ship_post_id'];
        $inventory = helm(InventoryRepository::class);
        $product = helm(ProductRepository::class)->findBySlug('acu_mk1');
        $inventory->insert(new Item(['user_id' => 0, 'product_id' => $product->id, 'location_type' => LocationType::Ship, 'location_id' => $wreckId]));
        $action = $this->queue($ship, ActionType::Salvage, ['discovery_key' => 'v1:wreck:1']);
        $this->sim->runFor(60);
        helm(ShipStateRepository::class)->find($wreckId)->node_id = $this->tester->haveSimulationNode(1.0)->id;
        $this->sim->runFor(60);
        $this->assertSame('target_unavailable', $action->result['stop_reason']);
        $this->assertCount(1, $action->result['items']);
        $this->assertCount(1, $inventory->findAtLocation(0, LocationType::Ship, $wreckId));
        $this->assertNull($action->deferred_until);
    }

    public function test_initial_survey_completes_structure_without_revealing_resource_or_salvage_targets(): void
    {
        $ship = $this->sim->createShipAtNode('Chart system', 1, $this->nodeId);
        $repo = helm(DiscoveryRepository::class);
        $service = helm(DiscoveryService::class);
        $repo->addScanWork(1, $this->nodeId, 'survey', 20.0);
        $this->assertFalse($service->surveyCoverage(1, $this->nodeId)->complete());
        $action = $this->queue($ship, ActionType::Survey);
        $this->sim->runFor(300);
        $this->assertSame(ActionStatus::Fulfilled, $action->status);
        $this->assertTrue($action->result['survey_complete']);
        $this->assertSame('survey_complete', $action->result['stop_reason']);
        $this->assertTrue($service->surveyCoverage(1, $this->nodeId)->complete());
        $this->assertFalse($service->surveyCoverage(2, $this->nodeId)->complete());
        $this->assertNotEmpty($action->result['discoveries']);
        foreach ($action->result['discoveries'] as $find) {
            $this->assertContains($find['kind'], ['planet', 'belt']);
        }
        $this->assertNull($repo->deposit($this->nodeId, 'v1:deposit:1'));
        $this->assertNull($repo->wreck($this->nodeId, 'v1:wreck:1'));
        $this->assertNull($ship->getState()->current_action_id);
        $this->assertSame(0, $this->sim->advance(3600)->processed);
        $repo->addScanWork(1, $this->nodeId, 'resources', 3.0);
        $focused = $this->queue($ship, ActionType::Survey, ['focus' => 'system']);
        $this->sim->runFor(300);
        $this->assertSame(ActionStatus::Running, $focused->status);
        $this->assertSame('deposit', $focused->result['discoveries'][0]['kind']);
        $this->sim->stop($focused->id);
    }

    public function test_partial_system_survey_resumes_until_all_structure_is_charted(): void
    {
        $ship = $this->sim->createShipAtNode('Resume survey', 1, $this->nodeId);
        $first = $this->queue($ship, ActionType::Survey);
        $this->sim->runFor(300);
        $work = $first->result['survey_work'];
        $this->sim->stop($first->id);
        $this->assertFalse(helm(DiscoveryService::class)->surveyCoverage(1, $this->nodeId)->complete());
        $resumed = $this->queue($ship, ActionType::Survey);
        $this->assertEqualsWithDelta($work, $resumed->result['survey_work'], 0.000001);
        $this->sim->runFor(4 * 3600);
        $this->assertSame('survey_complete', $resumed->result['stop_reason']);
        $this->assertSame(ActionStatus::Fulfilled, $resumed->status);
        $this->assertTrue(helm(DiscoveryService::class)->surveyCoverage(1, $this->nodeId)->complete());
    }

    public function test_empty_structure_requires_a_checkpoint_before_becoming_charted(): void
    {
        $container = Environment::create('empty-system-survey');
        $node = $container->get(NodeRepository::class)->create(0, 0, 0, NodeType::System);
        $sim = $container->get(Simulation::class);
        $sim->setSystem($node->id, new Star('EMPTY_10', null, 'B2V', 2.0, 0.0, 0.0));
        $ship = $sim->createShipAtNode('Empty structure', 1, $node->id);
        $discoveries = $container->get(DiscoveryService::class);
        $coverage = ['survey_discovered' => 0, 'survey_total' => 0, 'survey_complete' => false];
        $this->assertSame($coverage, $discoveries->surveyCoverage(1, $node->id)->progress());
        $catalog = $container->get(SystemCatalog::class);
        $deposit = $catalog->focusedCandidate($node->id, SearchKind::Resources, 1);
        $repository = $container->get(DiscoveryRepository::class);
        $container->get(Transactions::class)->run(function () use ($repository, $node, $discoveries, $deposit): void {
            $repository->lockSystem($node->id);
            $discoveries->record(1, $node->id, $deposit);
        });
        $this->assertSame($coverage, $discoveries->surveyCoverage(1, $node->id)->progress());
        $this->assertFalse($discoveries->surveyCoverage(1, $node->id)->complete());
        $action = $sim->dispatch($ship->getId(), ActionType::Survey, ['node_id' => $node->id]);
        $sim->runFor(300);
        $this->assertSame(ActionStatus::Fulfilled, $action->status);
        $this->assertSame([], $action->result['discoveries']);
        $this->assertTrue($discoveries->surveyCoverage(1, $node->id)->complete());
        $this->assertSame([...$coverage, 'survey_complete' => true], $discoveries->surveyCoverage(1, $node->id)->progress());
        $this->assertSame([$deposit->key], array_column($repository->known(1, $node->id), 'key'));
        $this->assertNull($repository->deposit($node->id, 'v1:deposit:1'));
    }

    private function surveyAll(Ship $ship): int
    {
        // Recovery tests arrange known-world fixtures; pacing has separate action-level tests.
        $user = $ship->getOwnerId();
        helm(DiscoveryRepository::class)->addScanWork($user, $this->nodeId, 'survey', 20.0);
        $this->runAction($ship, ActionType::Survey);
        helm(Transactions::class)->run(function () use ($user): void {
            $repository = helm(DiscoveryRepository::class);
            $repository->lockSystem($this->nodeId);
            $service = helm(DiscoveryService::class);
            $service->record($user, $this->nodeId, new DepositCandidate('v1:deposit:1', ResourceType::NickelOre, 59));
            if ($repository->wreck($this->nodeId, 'v1:wreck:1') === null) {
                $service->record($user, $this->nodeId, new WreckCandidate('v1:wreck:1', 'acu_mk1'));
            } else {
                $this->assertNotNull($service->rediscover($user, $this->nodeId, SearchKind::Salvage, 'v1:wreck:1'));
            }
        });
        return 1;
    }

    /** @param array<string, mixed> $params */
    private function queue(Ship $ship, ActionType $type, array $params = []): Action
    {
        return $this->sim->dispatch($ship->getId(), $type, ['node_id' => $this->nodeId, ...$params]);
    }

    /** @param array<string, mixed> $params */
    private function runAction(Ship $ship, ActionType $type, array $params = []): Action
    {
        $action = $this->queue($ship, $type, $params);
        if ($type === ActionType::Survey) {
            $this->sim->runFor(300);
            if (!$action->status->isFinalState()) {
                $this->sim->stop($action->id);
            }
        } else {
            $this->sim->advanceUntilIdle();
        }
        return $this->sim->findAction($action->id);
    }
}
