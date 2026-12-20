<?php

declare(strict_types=1);

namespace Tests\Wpunit\Discovery\Systems;

use Helm\CLI\ActionCommand;
use Helm\Database\Schema;
use Helm\Discovery\Systems\Contracts\SystemCatalog;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Database\Contracts\Transactions;
use Helm\Discovery\Systems\DiscoveryKind;
use Helm\Discovery\Systems\DiscoveryService;
use Helm\Discovery\Systems\Generation\DepositCandidate;
use Helm\Discovery\Systems\Generation\WreckCandidate;
use Helm\Generation\ResourceType;
use Helm\Discovery\Systems\Observation;
use Helm\Discovery\Systems\SearchProgress;
use Helm\Discovery\Systems\SearchKind;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Inventory\Models\Item;
use Helm\Products\Contracts\ProductRepository;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\ActionFactory;
use Helm\ShipLink\ActionProcessor;
use Helm\ShipLink\ActionResolver;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Models\Action;
use Helm\Ships\ShipPost;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;
use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\ShipLink\ShipFactory;
use Helm\Celestials\CelestialService;
use Helm\Origin\Origin;
use Helm\Simulation\Environment;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\NodeType;
use Helm\Simulation\Simulation;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\ActionCancellation;
use Helm\ShipLink\ClaimLostException;
use Helm\ShipLink\Broadcasting\ShipActionUpdated;
use Helm\ShipLink\Broadcasting\ShipStateUpdated;
use RuntimeException;
use wpdb;
use WP_REST_Request;

/** @property WpunitTester $tester */
class SystemActionsTest extends WPTestCase
{
    private int $nodeId;
    private ShipPost $ship;

    public function set_up(): void
    {
        parent::set_up();
        Date::setTestNow(Date::now());
        $this->tester->haveOrigin();
        wp_set_current_user(1);
        $star = $this->tester->haveStar(['id' => 'PROTO_TEST', 'name' => 'Prototype system']);
        $this->nodeId = $this->tester->getNodeForStar($star)->id;
        $this->ship = $this->tester->haveShip(['node_id' => $this->nodeId]);
        $this->tester->fakeEventDispatcher([ActionFactory::class, ActionResolver::class]);
    }

    public function tear_down(): void
    {
        Date::setTestNow();
        parent::tear_down();
    }

    public function test_one_charge_can_reveal_both_kinds_and_resuming_retains_both_studies(): void
    {
        $repo = helm(DiscoveryRepository::class);
        $owner = $this->ship->ownerId();
        $node = $this->nodeId;
        foreach (SearchKind::cases() as $kind) {
            $repo->saveProgress($owner, $node, $kind, new SearchProgress(nextWork: 0.01));
        }
        $action = $this->queue($this->ship, ActionType::Survey, ['focus' => 'system']);
        $quote = $action->result;
        Date::setTestNow($action->deferred_until);
        $action = helm(ActionResolver::class)->resolve($action->id);
        $result = $action->result;
        $this->assertSame(ActionStatus::Running, $action->status);
        $this->assertSame(['deposit', 'wreck'], array_column($result['discoveries'], 'kind'));
        foreach ($result['discoveries'] as $finding) {
            $this->assertArrayNotHasKey('discovered_at', $finding);
            $this->assertSame(300, $finding['elapsed_seconds']);
        }
        $this->assertEqualsWithDelta($quote['power_per_hour'] / 12, $result['spent_power'], 1e-9);
        $this->assertEqualsWithDelta($quote['resource_rate'] / 12, $result['resource_work'], 1e-9);
        $this->assertEqualsWithDelta($quote['salvage_rate'] / 12, $result['salvage_work'], 1e-9);
        $this->assertArrayNotHasKey('next_work', $result);
        $this->assertSame([], $repo->availableKeys($owner, $node, SearchKind::Resources));
        $this->assertSame([], $repo->availableKeys($owner, $node, SearchKind::Salvage));
        $this->assertSame([$result['discoveries'][1]['key']], $repo->availableKeys($owner + 1, $node, SearchKind::Salvage));

        helm(ActionCancellation::class)->cancel($action->id);
        $other = $this->tester->haveShip(['ownerId' => $owner, 'node_id' => $node]);
        $restart = $this->queue($other, ActionType::Survey, ['focus' => 'system']);
        foreach (['survey_work', 'resource_work', 'salvage_work'] as $field) {
            $this->assertEqualsWithDelta($result[$field], $restart->result[$field], 1e-9);
        }
        $this->assertSame([], $restart->result['discoveries']);
    }

    /** @return array<string, array{int}> */
    public static function speeds(): array
    {
        return ['normal' => [1], 'accelerated' => [60]];
    }

    /** @dataProvider speeds */
    public function test_equal_game_time_yields_the_same_findings_charge_and_ore(int $speed): void
    {
        $start = Date::now()->setMicrosecond(0);
        Date::setTestNow($start);
        $clock = helm(GameClock::class);
        $clock->changeSpeed($speed);
        try {
            $knowledge = helm(DiscoveryRepository::class);
            $pilot = $this->ship->ownerId();
            foreach (SearchKind::cases() as $kind) {
                $knowledge->saveProgress($pilot, $this->nodeId, $kind, new SearchProgress(nextWork: 0.01));
            }
            $ship = helm(ShipFactory::class)->build($this->ship->postId());
            $ship->getState()->power_full_at = Date::addSeconds($start, 300);
            $ship->getState()->shields_full_at = Date::addSeconds($start, 300);
            $scan = $this->queue($this->ship, ActionType::Survey, ['focus' => 'system']);
            $due = Date::addSeconds($start, 300);
            $this->assertEquals($due, $scan->deferred_until);
            Date::advanceTestNow(intdiv(360, $speed));
            $this->assertEquals($ship->power()->getMaxPower(), $ship->power()->getCurrentPower());
            $this->assertEquals($ship->shields()->getMaxStrength(), $ship->shields()->getCurrentStrength());
            $resolved = helm(ActionResolver::class)->resolve($scan->id);
            $this->assertEquals([$due, $due], array_column($knowledge->known($pilot, $this->nodeId), 'discoveredAt'));
            $this->assertEqualsWithDelta($scan->result['power_per_hour'] / 12, $resolved->result['spent_power'], 1e-9);
            $this->assertEqualsWithDelta($scan->result['resource_rate'] / 12, $resolved->result['resource_work'], 1e-9);
            helm(ActionCancellation::class)->cancel($scan->id);

            $key = $resolved->result['discoveries'][0]['key'];
            $knowledge->setRemainingUnits($this->nodeId, $key, 10);
            $mine = $this->queue($this->ship, ActionType::Mine, ['discovery_key' => $key]);
            $this->assertEquals(Date::addSeconds($start, 360), $mine->created_at);
            Date::advanceTestNow(intdiv(120, $speed));
            $done = helm(ActionResolver::class)->resolve($mine->id);
            $this->assertSame(10, $done->result['quantity']);
            $this->assertEquals(2.0, $done->result['spent_power']);
            $this->assertEquals(Date::addSeconds($start, 480), $done->updated_at);
            $actions = helm(ActionRepository::class);
            $this->assertSame(0, $actions->deleteOldCompleted($start));
            $this->assertGreaterThan(0, $actions->deleteOldCompleted(Date::addSeconds(Date::now(), 1)));
        } finally {
            Date::setTestNow($start);
            $clock->changeSpeed(1);
        }
    }

    public function test_delayed_system_scan_records_both_finds_at_the_checkpoint(): void
    {
        $repo = helm(DiscoveryRepository::class);
        $owner = $this->ship->ownerId();
        foreach (SearchKind::cases() as $kind) {
            $repo->saveProgress($owner, $this->nodeId, $kind, new SearchProgress(nextWork: 0.01));
        }
        $action = $this->queue($this->ship, ActionType::Survey, ['focus' => 'system']);
        $due = $action->deferred_until->setMicrosecond(0);
        Date::setTestNow(Date::addSeconds($action->deferred_until, 7200));
        helm(ActionResolver::class)->resolve($action->id);
        $this->assertEquals([$due, $due], array_column($repo->known($owner, $this->nodeId), 'discoveredAt'));
    }

    public function test_two_ships_share_search_work_and_cross_each_threshold_once(): void
    {
        $owner = $this->ship->ownerId();
        $other = $this->tester->haveShip(['ownerId' => $owner, 'node_id' => $this->nodeId]);
        $repo = helm(DiscoveryRepository::class);
        foreach (SearchKind::cases() as $kind) {
            $repo->saveProgress($owner, $this->nodeId, $kind, new SearchProgress(nextWork: 0.01));
        }
        $first = $this->queue($this->ship, ActionType::Survey, ['focus' => 'system']);
        $second = $this->queue($other, ActionType::Survey, ['focus' => 'system']);
        Date::setTestNow($first->deferred_until);
        $this->assertSame(2, helm(ActionProcessor::class)->processReady()->processed);

        $actions = helm(ActionRepository::class);
        $finds = $actions->find($first->id)->result['discoveries'];
        $this->assertSame(['deposit', 'wreck'], array_column($finds, 'kind'));
        $this->assertSame(array_column($finds, 'key'), array_column($repo->known($owner, $this->nodeId), 'key'));
        $this->assertSame([], $actions->find($second->id)->result['discoveries']);
        foreach (SearchKind::cases() as $kind) {
            $progress = $repo->progress($owner, $this->nodeId, $kind);
            $rate = $kind === SearchKind::Resources ? 'resource_rate' : 'salvage_rate';
            $expected = ($first->result[$rate] + $second->result[$rate]) * $first->result['cycle_seconds'] / 3600;
            $this->assertEqualsWithDelta($expected, $progress->work, 1e-9);
            $this->assertSame(1, $progress->finds);
        }
    }

    public function test_an_old_system_offers_only_active_unknown_supply_and_rolls_back_allocation(): void
    {
        $node = $this->nodeId;
        $repo = helm(DiscoveryRepository::class);
        $service = helm(DiscoveryService::class);
        $kind = SearchKind::Resources;
        $repo->lockSystem($node);
        for ($i = 1; $i <= 50; $i++) {
            $service->record(1, $node, new DepositCandidate("ore-{$i}", ResourceType::IronOre, 50));
            $repo->setRemainingUnits($node, "ore-{$i}", $i <= 45 ? 0 : 5);
        }
        $this->assertSame([], $repo->availableKeys(1, $node, $kind));
        $this->assertSame(['ore-46', 'ore-47', 'ore-48', 'ore-49', 'ore-50'], $repo->availableKeys(2, $node, $kind));
        $this->assertSame([], $repo->known(2, $node));
        $observation = $service->rediscover(2, $node, $kind, 'ore-49');
        $this->assertSame(5, $observation->details['remaining_units']);
        $this->assertCount(4, $repo->availableKeys(2, $node, $kind));
        $this->assertNull($service->rediscover(2, $node, $kind, 'ore-49'));
        $repo->setRemainingUnits($node, 'ore-48', 0);
        $this->assertNull($service->rediscover(2, $node, $kind, 'ore-48'));
        try {
            helm(Transactions::class)->run(function () use ($repo, $node, $kind, $service): void {
                $repo->lockSystem($node);
                $this->assertSame(1, $repo->allocateIndex($node, $kind));
                $service->record(2, $node, new DepositCandidate('rolled-back', ResourceType::IronOre, 50));
                throw new RuntimeException('Abort discovery');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Abort discovery', $exception->getMessage());
        }
        $this->assertNull($repo->deposit($node, 'rolled-back'));
        $this->assertCount(1, $repo->known(2, $node));
        $this->assertSame(1, $repo->allocateIndex($node, $kind));
        $this->assertSame(1, $repo->allocateIndex($node, SearchKind::Salvage));
        $this->assertSame(2, $repo->allocateIndex($node, $kind));
    }

    public function test_database_and_memory_catalog_adapters_produce_the_same_system_contents(): void
    {
        $production = helm(SystemCatalog::class);
        $star = helm(CelestialService::class)->getStarAtNode($this->nodeId)->toStar();
        $seed = helm(Origin::class)->config()->masterSeed;
        $container = Environment::create($seed);
        $node = $container->get(NodeRepository::class)->create(0.0, 0.0, 0.0, NodeType::System);
        $container->get(Simulation::class)->setSystem($node->id, $star);
        $memory = $container->get(SystemCatalog::class);
        $this->assertEquals($production->candidates($this->nodeId), $memory->candidates($node->id));

        foreach ([SearchKind::Resources, SearchKind::Salvage] as $focus) {
            $find = $production->focusedCandidate($this->nodeId, $focus, 10_000);
            $this->assertNotNull($find);
            $this->assertEquals($find, $memory->focusedCandidate($node->id, $focus, 10_000));
        }
        $this->assertNull($production->focusedCandidate(0, SearchKind::Resources, 1));
        $this->assertNull($memory->focusedCandidate(0, SearchKind::Resources, 1));
    }

    public function test_catalog_reads_do_not_create_supply_or_reveal_candidates(): void
    {
        $catalog = helm(SystemCatalog::class);
        $repository = helm(DiscoveryRepository::class);
        $inventory = helm(InventoryRepository::class);
        $before = array_column($inventory->findForUser(0), 'id');
        $this->assertEquals($catalog->candidates($this->nodeId), $catalog->candidates($this->nodeId));
        $deposit = $catalog->focusedCandidate($this->nodeId, SearchKind::Resources, 10_000);
        $wreck = $catalog->focusedCandidate($this->nodeId, SearchKind::Salvage, 10_000);

        $this->assertNull($repository->deposit($this->nodeId, $deposit->key));
        $this->assertNull($repository->wreck($this->nodeId, $wreck->key));
        $this->assertSame($before, array_column($inventory->findForUser(0), 'id'));
        $this->assertSame([], $repository->known($this->ship->ownerId(), $this->nodeId));
        $this->assertSame([], $repository->known(999, $this->nodeId));
    }

    public function test_survey_result_publishes_private_structural_coverage(): void
    {
        $action = $this->queue($this->ship, ActionType::Survey);
        $this->assertSame(0, $action->result['survey_discovered']);
        $this->assertGreaterThan(0, $action->result['survey_total']);
        helm(DiscoveryRepository::class)->addScanWork($this->ship->ownerId(), $this->nodeId, 'survey', 20.0);
        Date::setTestNow($action->deferred_until);
        $resolved = helm(ActionResolver::class)->resolve($action->id);
        $this->assertSame(ActionStatus::Fulfilled, $resolved->status);
        $this->assertSame($resolved->result['survey_total'], $resolved->result['survey_discovered']);
        $stored = helm(ActionRepository::class)->find($action->id);
        $this->assertSame($resolved->result['survey_discovered'], $stored->result['survey_discovered']);
    }

    public function test_survey_reads_one_batch_of_current_keys_and_reuses_full_system_records(): void
    {
        $node = $this->nodeId;
        $owner = $this->ship->ownerId();
        $shipId = $this->ship->postId();
        wp_set_current_user($owner);
        $repo = helm(DiscoveryRepository::class);
        $bodies = helm(SystemCatalog::class)->candidates($node);
        $this->assertGreaterThan(1, count($bodies));
        $repo->lockSystem($node);
        $repo->remember($owner, $node, new Observation('old:planet', DiscoveryKind::Planet, 'Historical', [], Date::now()));
        $repo->remember($owner, $node, $bodies[0]->toObservation(Date::now()));
        $repo->remember($owner + 1, $node, $bodies[1]->toObservation(Date::now()));
        $repo->addScanWork($owner, $node, 'survey', 20.0);
        $table = Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE);
        $reads = [];
        $trace = static function (string $sql) use (&$reads, $table): string {
            if (str_starts_with($sql, 'SELECT discovery_key') && str_contains($sql, "FROM {$table}")) {
                $reads[] = $sql;
            }
            return $sql;
        };
        add_filter('query', $trace);
        try {
            $preview = new WP_REST_Request('GET', "/helm/v1/ships/{$shipId}/actions/system-scan-preview");
            $preview->set_param('node_id', $node);
            $preview->set_param('focus', 'survey');
            $this->assertFalse(rest_do_request($preview)->get_data()['survey_complete']);
            $this->assertCount(1, $reads);
            $queued = $this->queue($this->ship, ActionType::Survey);
            $this->assertSame(1, $queued->result['survey_discovered']);
            $this->assertCount(2, $reads);
            Date::setTestNow($queued->deferred_until);
            $resolved = helm(ActionResolver::class)->resolve($queued->id);
            $this->assertCount(3, $reads);
            $this->assertSame(array_slice(array_column($bodies, 'key'), 1), array_column($resolved->result['discoveries'], 'key'));
            $this->assertSame(count($bodies), $resolved->result['survey_discovered']);
            $this->assertTrue($resolved->result['survey_complete']);
            foreach ($reads as $sql) {
                $this->assertStringStartsWith('SELECT discovery_key FROM', $sql);
                $this->assertStringContainsString('discovery_key IN (', $sql);
                $this->assertStringNotContainsString('FOR UPDATE', $sql);
            }

            $reads = [];
            $records = rest_do_request(new WP_REST_Request('GET', "/helm/v1/ships/{$shipId}/exploration"))->get_data();
            $this->assertTrue($records['survey_complete']);
            $this->assertCount(count($bodies) + 1, $records['discoveries']);
            $this->assertCount(1, $reads);
            $this->assertStringContainsString('observation', $reads[0]);
        } finally {
            remove_filter('query', $trace);
        }
    }

    public function test_survey_counts_a_concurrent_discovery_without_claiming_it_again(): void
    {
        $node = $this->nodeId;
        $owner = $this->ship->ownerId();
        $repo = helm(DiscoveryRepository::class);
        $queued = $this->queue($this->ship, ActionType::Survey);
        $bodies = helm(SystemCatalog::class)->candidates($node);
        $repo->lockSystem($node);
        $repo->addScanWork($owner, $node, 'survey', 20.0);
        $original = $bodies[0]->toObservation(Date::now());
        $repo->remember($owner, $node, $original);

        // Model the snapshot taken before a competing survey committed under the node lock.
        $snapshot = static fn (string $sql): string =>
            str_starts_with($sql, 'SELECT discovery_key FROM') && !str_ends_with($sql, 'FOR UPDATE')
                ? $sql . ' AND 1 = 0' : $sql;
        Date::setTestNow($queued->deferred_until);
        add_filter('query', $snapshot);
        try {
            $resolved = helm(ActionResolver::class)->resolve($queued->id);
        } finally {
            remove_filter('query', $snapshot);
        }
        $this->assertSame(ActionStatus::Fulfilled, $resolved->status);
        $this->assertSame(count($bodies), $resolved->result['survey_discovered']);
        $this->assertSame(array_slice(array_column($bodies, 'key'), 1), array_column($resolved->result['discoveries'], 'key'));
        $this->assertEquals($original->discoveredAt, $repo->knownByKey($owner, $node, $original->key)->discoveredAt);
    }

    public function test_a_colliding_key_cannot_claim_a_body_or_spend_more_survey_power(): void
    {
        $node = $this->nodeId;
        $owner = $this->ship->ownerId();
        $repo = helm(DiscoveryRepository::class);
        $body = helm(SystemCatalog::class)->candidates($node)[0];
        $repo->lockSystem($node);
        $repo->remember($owner, $node, new Observation($body->key . ' ', DiscoveryKind::Planet, 'Old key', [], Date::now()));
        $repo->addScanWork($owner, $node, 'survey', 20.0);
        $queued = $this->queue($this->ship, ActionType::Survey);
        $this->assertSame(0, $queued->result['survey_discovered']);
        Date::setTestNow($queued->deferred_until);
        $this->assertSame(1, helm(ActionProcessor::class)->processReady()->retried);
        $this->assertEquals($queued->result, helm(ActionRepository::class)->find($queued->id)->result);
        $this->assertSame(20.0, $repo->scanWork($owner, $node, 'survey'));
        $this->assertNull($repo->knownByKey($owner, $node, $body->key));
    }

    /** @dataProvider surveyInterruptions */
    public function test_retry_replays_the_original_survey_checkpoint_once(bool $staleWork): void
    {
        global $wpdb;
        $node = $this->nodeId;
        $owner = $this->ship->ownerId();
        $repo = helm(DiscoveryRepository::class);
        $repo->addScanWork($owner, $node, 'survey', 20.0);
        $queued = $this->queue($this->ship, ActionType::Survey);
        $worker = helm(ActionProcessor::class);
        Date::setTestNow($queued->deferred_until);
        $table = Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE);
        $inserts = 0;
        $work = Schema::table(Schema::TABLE_SYSTEM_SCAN_WORK);
        $interrupt = static function (string $sql) use ($table, $work, $staleWork, &$inserts): string {
            if ($staleWork && str_starts_with($sql, "INSERT INTO {$work} ")) {
                return "SIGNAL SQLSTATE 'HY000' SET MYSQL_ERRNO = 1020, MESSAGE_TEXT = 'Record has changed since last read'";
            }
            if (!$staleWork && str_starts_with($sql, "INSERT INTO {$table} ") && ++$inserts === 2) {
                return "SIGNAL SQLSTATE 'HY000' SET MESSAGE_TEXT = 'Failed second body'";
            }
            return $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $interrupt);
        try {
            $this->assertSame(1, $worker->processReady()->retried);
        } finally {
            remove_filter('query', $interrupt);
            $wpdb->suppress_errors($previous);
        }
        $this->assertSame([], $repo->known($owner, $node));
        $this->assertSame(20.0, $repo->scanWork($owner, $node, 'survey'));
        Date::advanceTestNow(60);
        $this->assertSame(1, $worker->processReady()->processed);
        $stored = helm(ActionRepository::class)->find($queued->id);
        $this->assertSame(ActionStatus::Fulfilled, $stored->status);
        $this->assertSame(1, $stored->result['completed_cycles']);
        $this->assertSame($queued->deferred_until->getTimestamp(), $stored->deferred_until->getTimestamp());
        $this->assertCount($stored->result['survey_total'], $stored->result['discoveries']);
        $this->assertSame(array_column($stored->result['discoveries'], 'key'), array_column($repo->known($owner, $node), 'key'));
        foreach ($repo->known($owner, $node) as $observation) {
            $this->assertSame($queued->deferred_until->getTimestamp(), $observation->discoveredAt->getTimestamp());
        }
    }

    /** @return array<string, array{bool}> */
    public static function surveyInterruptions(): array
    {
        return ['stale scan work' => [true], 'failed second body' => [false]];
    }

    /** @dataProvider recoveryTargets */
    public function test_recovery_reads_only_the_selected_observation(ActionType $type, string $key): void
    {
        global $wpdb;
        $this->surveyAll($this->ship);
        // Valid JSON, but not an observation. A full history read would fail to decode it.
        $this->assertNotFalse($wpdb->insert(Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE), [
            'user_id' => $this->ship->ownerId(),
            'node_id' => $this->nodeId,
            'discovery_key' => 'unrelated',
            'observation' => 'null',
        ]));
        $action = $this->runAction($this->ship, $type, ['discovery_key' => $key]);
        $this->assertSame(1, $action->result['completed_cycles']);
        if ($type === ActionType::Mine) {
            $this->assertSame(10, $action->result['quantity']);
        } else {
            $this->assertCount(1, $action->result['items']);
        }
        $service = helm(DiscoveryService::class);
        $owner = $this->ship->ownerId();
        $this->assertNull($service->findKnownTarget($owner, $this->nodeId, 'absent', DiscoveryKind::Deposit));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Invalid observation unrelated for pilot {$owner} at node {$this->nodeId}");
        $service->findKnownTarget($owner, $this->nodeId, 'unrelated', DiscoveryKind::Deposit);
    }

    /** @return array<string, array{ActionType, string}> */
    public static function recoveryTargets(): array
    {
        return [
            'deposit' => [ActionType::Mine, 'v1:deposit:1'],
            'wreck' => [ActionType::Salvage, 'v1:wreck:1'],
        ];
    }

    public function test_survey_progress_is_private_and_rewards_are_not_reserved(): void
    {
        $this->surveyAll($this->ship);
        $first = helm(DiscoveryRepository::class)->known($this->ship->ownerId(), $this->nodeId);
        $this->assertNotEmpty($first);
        $this->assertSame([], helm(DiscoveryRepository::class)->known(999, $this->nodeId));
        $other = $this->tester->haveShip(['ownerId' => 999, 'node_id' => $this->nodeId]);
        $this->surveyAll($other);
        $second = helm(DiscoveryRepository::class)->known(999, $this->nodeId);
        $this->assertSame(array_column($first, 'key'), array_column($second, 'key'));
        $wrecks = array_values(array_filter($first, fn (Observation $find) => $find->kind === DiscoveryKind::Wreck));
        $otherWrecks = array_values(array_filter($second, fn (Observation $find) => $find->kind === DiscoveryKind::Wreck));
        $this->assertSame($wrecks[0]->details['ship_id'], $otherWrecks[0]->details['ship_id']);
    }

    public function test_two_pilots_share_final_units_without_replenishment_or_repeat_rewards(): void
    {
        global $wpdb;
        $this->surveyAll($this->ship);
        $other = $this->tester->haveShip(['ownerId' => 999, 'node_id' => $this->nodeId]);
        $this->surveyAll($other);
        $table = Schema::table(Schema::TABLE_RESOURCE_DEPOSITS);
        $wpdb->update($table, ['remaining_units' => 3], ['node_id' => $this->nodeId]);
        $first = $this->queue($this->ship, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
        $second = $this->queue($other, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
        Date::setTestNow($first->deferred_until);
        $resolved = helm(ActionResolver::class)->resolve($first->id);
        $this->assertSame(3, $resolved->result['quantity']);
        $resolvedOther = helm(ActionResolver::class)->resolve($second->id);
        $this->assertSame(0, $resolvedOther->result['quantity']);
        $this->assertSame(0, (int) helm(DiscoveryRepository::class)->deposit($this->nodeId, 'v1:deposit:1')['remaining_units']);
        $repeat = $this->runAction($this->ship, ActionType::Survey, ['focus' => 'system']);
        $this->assertSame([], $repeat->result['discoveries']);
        $this->assertSame(0, (int) helm(DiscoveryRepository::class)->deposit($this->nodeId, 'v1:deposit:1')['remaining_units']);
        try {
            helm(ActionResolver::class)->resolve($first->id);
            $this->fail('Repeated resolution must be rejected.');
        } catch (ActionException $error) {
            $this->assertStringContainsString('already', $error->getMessage());
        }
    }

    public function test_salvage_transfers_the_existing_module_and_only_one_pilot_can_take_it(): void
    {
        $this->surveyAll($this->ship);
        $other = $this->tester->haveShip(['ownerId' => 999, 'node_id' => $this->nodeId]);
        $this->surveyAll($other);
        $wreck = helm(DiscoveryRepository::class)->wreck($this->nodeId, 'v1:wreck:1');
        $this->assertNotEmpty(ShipPost::fromId((int) $wreck['ship_post_id'])->shipId());
        $inventory = helm(InventoryRepository::class);
        $before = $inventory->findAtLocation(0, LocationType::Ship, (int) $wreck['ship_post_id'])[0];
        $first = $this->queue($this->ship, ActionType::Salvage, ['discovery_key' => 'v1:wreck:1']);
        $second = $this->queue($other, ActionType::Salvage, ['discovery_key' => 'v1:wreck:1']);
        Date::setTestNow($first->deferred_until);
        $result = helm(ActionResolver::class)->resolve($first->id);
        $this->assertSame($before->id, $result->result['items'][0]['inventory_id']);
        $after = $inventory->find($before->id);
        $this->assertSame($this->ship->ownerId(), $after->user_id);
        $this->assertSame($this->ship->postId(), $after->location_id);
        $this->assertNull($after->slot);
        $this->assertSame($before->product_id, $after->product_id);
        $this->assertSame($before->life, $after->life);
        $this->assertSame($before->usage_count, $after->usage_count);
        $this->assertFalse($inventory->transfer($before, 999, LocationType::Ship, 999));
        $this->assertSame($after->location_id, $inventory->find($before->id)->location_id);
        $this->assertSame($before->meta['origin_ref'], $after->meta['origin_ref']);
        // The other player's historical observation is not silently refreshed.
        $known = helm(DiscoveryRepository::class)->known(999, $this->nodeId);
        $observation = array_values(array_filter($known, fn (Observation $find) => $find->kind === DiscoveryKind::Wreck))[0];
        $this->assertSame('salvageable', $observation->details['status']);
        $this->assertEquals($observation->discoveredAt, $observation->lastObservedAt);
        $discoveredAt = $observation->discoveredAt;
        $empty = helm(ActionResolver::class)->resolve($second->id);
        $this->assertSame([], $empty->result['items']);
        $known = helm(DiscoveryRepository::class)->known(999, $this->nodeId);
        $observation = array_values(array_filter($known, fn (Observation $find) => $find->kind === DiscoveryKind::Wreck))[0];
        $this->assertSame('stripped', $observation->details['status']);
        $this->assertEquals($discoveredAt, $observation->discoveredAt);
        $this->assertSame($second->deferred_until->getTimestamp(), $observation->lastObservedAt->getTimestamp());
    }

    public function test_full_cargo_rolls_back_reward_and_leaves_wreck_available(): void
    {
        $this->surveyAll($this->ship);
        $product = helm(ProductRepository::class)->findBySlug('iron_ore');
        helm(InventoryRepository::class)->insert(new Item([
            'user_id' => $this->ship->ownerId(), 'product_id' => $product->id,
            'location_type' => LocationType::Ship, 'location_id' => $this->ship->postId(), 'quantity' => 100000,
        ]));
        $action = $this->queue($this->ship, ActionType::Salvage, ['discovery_key' => 'v1:wreck:1']);
        Date::setTestNow($action->deferred_until);
        $resolved = helm(ActionResolver::class)->resolve($action->id);
        $this->assertSame('cargo_full', $resolved->result['stop_reason']);
        $this->assertSame('salvageable', helm(DiscoveryRepository::class)->wreck($this->nodeId, 'v1:wreck:1')['status']);
        $this->assertSame(ActionStatus::Partial, helm(ActionRepository::class)->find($action->id)->status);
    }

    /** @dataProvider failedCheckpointReads */
    public function test_failed_checkpoint_read_preserves_world_state(ActionType $type, string $table): void
    {
        global $wpdb;
        $this->surveyAll($this->ship);
        $repo = helm(DiscoveryRepository::class);
        $owner = $this->ship->ownerId();
        $work = $repo->scanWork($owner, $this->nodeId, 'resources');
        $wreck = $repo->wreck($this->nodeId, 'v1:wreck:1');
        $params = $type === ActionType::Survey ? ['focus' => 'system'] : ['discovery_key' => 'v1:wreck:1'];
        $action = $this->queue($this->ship, $type, $params);
        Date::setTestNow($action->deferred_until);
        $from = 'FROM ' . Schema::table($table) . ' ';
        $breakRead = static function (string $sql) use ($from): string {
            return str_contains($sql, $from) && str_ends_with($sql, 'FOR UPDATE')
                ? 'INVALID CHECKPOINT READ' : $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $breakRead);
        try {
            helm(ActionResolver::class)->resolve($action->id);
            $this->fail('A failed read must reject the checkpoint.');
        } catch (ActionException $error) {
            $this->assertNotNull($error->getPrevious());
        } finally {
            remove_filter('query', $breakRead);
            $wpdb->suppress_errors($previous);
        }
        $this->assertSame($work, $repo->scanWork($owner, $this->nodeId, 'resources'));
        $this->assertSame($wreck, $repo->wreck($this->nodeId, 'v1:wreck:1'));
    }

    /** @return array<string, array{ActionType, string}> */
    public static function failedCheckpointReads(): array
    {
        return [
            'retained scan work' => [ActionType::Survey, Schema::TABLE_SYSTEM_SCAN_WORK],
            'wreck inventory' => [ActionType::Salvage, Schema::TABLE_INVENTORY],
        ];
    }

    public function test_unknown_target_and_extra_params_are_rejected(): void
    {
        foreach ([['node_id' => $this->nodeId, 'cheat' => true], ['node_id' => $this->nodeId + 1]] as $params) {
            try {
                helm(ActionFactory::class)->create($this->ship->postId(), ActionType::Survey, $params);
                $this->fail('Invalid parameters must fail.');
            } catch (ActionException $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
        $this->expectException(ActionException::class);
        $this->queue($this->ship, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
    }

    public function test_sensor_specialization_changes_survey_time_and_power_is_required_at_launch(): void
    {
        global $wpdb;
        foreach (['acu_mk1' => 0.9, 'vrs_mk1' => 1.3, 'dsc_mk1' => 1.0] as $slug => $rate) {
            $ship = $this->tester->haveShip(['node_id' => $this->nodeId]);
            $product = helm(ProductRepository::class)->findBySlug($slug);
            $wpdb->update(Schema::table(Schema::TABLE_INVENTORY), ['product_id' => $product->id], [
                'location_id' => $ship->postId(), 'location_type' => LocationType::Ship->value, 'slot' => 'sensor',
            ]);
            $action = $this->queue($ship, ActionType::Survey);
            $this->assertEqualsWithDelta($rate, $action->result['work_per_hour'], 0.0001);
            $this->assertFalse($action->result['continuous']);
        }
        $states = helm(ShipStateRepository::class);
        $state = $states->find($this->ship->postId());
        $state->power_full_at = Date::addSeconds(Date::now(), 1000000);
        $states->update($state);
        $this->expectException(ActionException::class);
        $this->queue($this->ship, ActionType::Survey);
    }

    public function test_location_is_checked_again_at_completion(): void
    {
        $action = $this->queue($this->ship, ActionType::Survey);
        $states = helm(ShipStateRepository::class);
        $state = $states->find($this->ship->postId());
        Date::setTestNow($action->deferred_until);
        $state->node_id = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'ELSEWHERE']))->id;
        $states->update($state);
        try {
            helm(ActionResolver::class)->resolve($action->id);
            $this->fail('A moved ship must not survey the old system.');
        } catch (ActionException $error) {
            $this->assertStringContainsString('no longer', $error->getMessage());
        }
        $this->assertSame([], helm(DiscoveryRepository::class)->known($this->ship->ownerId(), $this->nodeId));
    }

    public function test_listing_supply_does_not_lock_other_systems(): void
    {
        global $wpdb;
        $other = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $repo = helm(DiscoveryRepository::class);
        $table = Schema::table(Schema::TABLE_RESOURCE_DEPOSITS);
        $node = $this->nodeId;
        // Keep the table small so a full scan is a plausible query plan.
        for ($i = 1; $i <= 7; $i++) {
            $repo->ensureDeposit($node, "ore-{$i}", 'iron_ore', 50);
        }
        try {
            $this->assertNotFalse($other->query('SET SESSION innodb_lock_wait_timeout = 1'));
            $this->assertNotFalse($other->query('START TRANSACTION'));
            $this->assertNotFalse($other->insert($table, [
                'node_id' => $node + 1,
                'discovery_key' => 'unrelated',
                'resource_slug' => 'iron_ore',
                'initial_units' => 10,
                'remaining_units' => 10,
            ]));
            $this->assertNotFalse($wpdb->query('SET SESSION innodb_lock_wait_timeout = 1'));
            $this->assertCount(7, $repo->availableKeys(2, $node, SearchKind::Resources));
        } finally {
            $other->query('ROLLBACK');
            $other->close();
            $wpdb->query('SET SESSION innodb_lock_wait_timeout = DEFAULT');
        }
    }

    public function test_overlapping_first_scan_work_in_different_systems(): void
    {
        $work = helm(DiscoveryRepository::class);
        $pilot = random_int(1000000, 2000000);
        $this->overlapInserts(
            Schema::TABLE_SYSTEM_SCAN_WORK,
            function () use ($work, $pilot): void {
                $this->assertSame(0.25, $work->addScanWork($pilot, 1, 'resources', 0.25));
                $this->assertSame(0.5, $work->addScanWork($pilot, 1, 'resources', 0.25));
            },
            function () use ($work, $pilot): void {
                $work->addScanWork($pilot + 1, 2, 'resources', 0.5);
                $this->assertSame(0.5, $work->scanWork($pilot + 1, 2, 'resources'));
            },
        );
    }

    public function test_creating_deposits_in_unrelated_systems_can_overlap(): void
    {
        $service = helm(DiscoveryService::class);
        $pilot = random_int(1000000, 2000000);
        $create = function (int $node) use ($service, $pilot): void {
            $candidate = new DepositCandidate('first', ResourceType::IronOre, 20);
            $find = $service->record($pilot + $node, $node, $candidate);
            $this->assertSame(20, $find->details['remaining_units']);
        };
        $this->overlapInserts(Schema::TABLE_RESOURCE_DEPOSITS, fn () => $create(1), fn () => $create(2));
    }

    public function test_creating_wrecks_in_unrelated_systems_can_overlap(): void
    {
        $service = helm(DiscoveryService::class);
        $repository = helm(DiscoveryRepository::class);
        $pilot = random_int(1000000, 2000000);
        $ships = [];
        $create = function (int $node) use ($service, $repository, $pilot, &$ships): void {
            $find = $service->record($pilot + $node, $node, new WreckCandidate('first', 'acu_mk1'));
            $wreck = $repository->wreck($node, 'first');
            $this->assertSame('salvageable', $find->details['status']);
            $this->assertSame($wreck['ship_post_id'], $find->details['ship_id']);
            $this->assertArrayHasKey('module', $find->details);
            $ships[$node] = $wreck['ship_post_id'];
        };
        $this->overlapInserts(Schema::TABLE_DERELICTS, fn () => $create(1), fn () => $create(2));
        $this->assertNotSame($ships[1], $ships[2]);
    }

    public function test_surveying_unknown_bodies_does_not_block_another_systems_first_discovery(): void
    {
        $repo = helm(DiscoveryRepository::class);
        $bodies = helm(SystemCatalog::class)->candidates($this->nodeId);
        $pilot = random_int(1000000, 2000000);
        $survey = function (int $node) use ($repo, $bodies, $pilot): void {
            $this->assertSame([], $repo->knownKeys($pilot + $node, $node, array_column($bodies, 'key')));
            $this->assertTrue($repo->remember($pilot + $node, $node, $bodies[0]->toObservation(Date::now())));
        };
        $this->overlapInserts(Schema::TABLE_SYSTEM_KNOWLEDGE, fn () => $survey(1), fn () => $survey(2));
    }

    public function test_first_observations_in_unrelated_systems_can_overlap(): void
    {
        $repo = helm(DiscoveryRepository::class);
        $service = helm(DiscoveryService::class);
        $pilot = random_int(1000000, 2000000);
        $discover = function (int $node) use ($repo, $service, $pilot): void {
            $repo->ensureDeposit($node, 'ore', 'iron_ore', 20);
            $find = $service->rediscover($pilot + $node, $node, SearchKind::Resources, 'ore');
            $this->assertSame(20, $find->details['remaining_units']);
            $this->assertCount(1, $repo->known($pilot + $node, $node));
        };
        $this->overlapInserts(Schema::TABLE_SYSTEM_KNOWLEDGE, fn () => $discover(1), fn () => $discover(2));
    }

    private function overlapInserts(string $name, callable $firstWrite, callable $secondWrite): void
    {
        global $wpdb;
        $original = $wpdb;
        $first = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $second = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $table = Schema::table($name);
        // Enter the other session just before the first session's INSERT reaches InnoDB.
        $overlapped = false;
        $overlap = static function (string $query) use ($second, $first, $table, $secondWrite, &$overlapped): string {
            global $wpdb;
            if (!$overlapped && str_starts_with(str_replace('`', '', $query), "INSERT INTO {$table} ")) {
                $overlapped = true;
                $wpdb = $second;
                try {
                    $secondWrite();
                } finally {
                    $wpdb = $first;
                }
            }
            return $query;
        };
        try {
            foreach ([$first, $second] as $connection) {
                $connection->set_prefix($original->prefix);
                $this->assertNotFalse($connection->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ'));
                $this->assertNotFalse($connection->query('SET SESSION innodb_lock_wait_timeout = 1'));
                $this->assertNotFalse($connection->query('START TRANSACTION'));
            }
            $wpdb = $first;
            add_filter('query', $overlap);
            $firstWrite();
            $this->assertTrue($overlapped);
        } finally {
            remove_filter('query', $overlap);
            $wpdb = $original;
            foreach ([$first, $second] as $connection) {
                $connection->query('ROLLBACK');
                $connection->close();
            }
        }
    }

    /** @dataProvider transientLockErrors */
    public function test_contended_scan_retries_the_same_checkpoint_once(int $errno, bool $duringWreck): void
    {
        global $wpdb;
        $work = helm(DiscoveryRepository::class);
        $owner = $this->ship->ownerId();
        $catalog = helm(SystemCatalog::class);
        $deposit = $catalog->focusedCandidate($this->nodeId, SearchKind::Resources, 1);
        $wreck = $catalog->focusedCandidate($this->nodeId, SearchKind::Salvage, 1);
        foreach (SearchKind::cases() as $kind) {
            $work->saveProgress($owner, $this->nodeId, $kind, new SearchProgress(nextWork: 0.01));
        }
        $action = $this->queue($this->ship, ActionType::Survey, ['focus' => 'system']);
        Date::setTestNow($action->deferred_until);
        $processor = helm(ActionProcessor::class);
        $inventory = Schema::table(Schema::TABLE_INVENTORY);
        $postsBefore = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts}");
        $itemsBefore = $wpdb->get_var("SELECT COUNT(*) FROM {$inventory}");
        // Wreck registration follows the ship, state and module inserts.
        $target = $duringWreck
            ? 'INSERT INTO ' . Schema::table(Schema::TABLE_DERELICTS) . ' '
            : 'SELECT work, finds, next_work FROM ' . Schema::table(Schema::TABLE_SYSTEM_SCAN_WORK) . ' ';
        $interrupt = static fn (string $sql): string =>
            str_starts_with(str_replace('`', '', $sql), $target)
                ? "SIGNAL SQLSTATE 'HY000' SET MYSQL_ERRNO = {$errno}, MESSAGE_TEXT = 'Injected checkpoint conflict'"
                : $sql;
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $interrupt);
        try {
            $result = $processor->processReady();
            $this->assertSame(1, $result->total());
            $this->assertSame(1, $result->retried);
            $this->assertSame(0, $result->failed);
        } finally {
            remove_filter('query', $interrupt);
            $wpdb->suppress_errors($previous);
        }
        $actions = helm(ActionRepository::class);
        $pending = $actions->find($action->id);
        $this->assertSame(ActionStatus::Running, $pending->status);
        $this->assertNull($pending->processing_at);
        $this->assertSame(Date::toString($action->deferred_until), Date::toString($pending->deferred_until));
        $this->assertEquals($action->result, $pending->result);
        $this->assertSame(0.0, $work->scanWork($owner, $this->nodeId, 'resources'));
        $this->assertSame(0.0, $work->scanWork($owner, $this->nodeId, 'salvage'));
        $this->assertNull($work->deposit($this->nodeId, $deposit->key));
        $this->assertNull($work->wreck($this->nodeId, $wreck->key));
        $this->assertSame($postsBefore, $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts}"));
        $this->assertSame($itemsBefore, $wpdb->get_var("SELECT COUNT(*) FROM {$inventory}"));
        $this->assertSame([], $work->known($owner, $this->nodeId));

        $this->assertSame(0, $processor->processReady()->total());
        Date::advanceTestNow(60);
        $this->assertSame(1, $processor->processReady()->processed);
        $this->assertSame(0, $processor->processReady()->total());
        $result = $actions->find($action->id)->result;
        $hours = $action->result['cycle_seconds'] / 3600;
        $this->assertSame(1, $result['completed_cycles']);
        $this->assertSame(['deposit', 'wreck'], array_column($result['discoveries'], 'kind'));
        $this->assertSame([$deposit->key, $wreck->key], array_column($result['discoveries'], 'key'));
        $this->assertSame([$deposit->key, $wreck->key], array_column($work->known($owner, $this->nodeId), 'key'));
        $this->assertEqualsWithDelta($action->result['power_per_hour'] * $hours, $result['spent_power'], 1e-9);
        $this->assertEqualsWithDelta($action->result['resource_rate'] * $hours, $work->scanWork($owner, $this->nodeId, 'resources'), 1e-9);
        $this->assertEqualsWithDelta($action->result['salvage_rate'] * $hours, $work->scanWork($owner, $this->nodeId, 'salvage'), 1e-9);
    }

    /** @return array<string, array{int, bool}> */
    public static function transientLockErrors(): array
    {
        return [
            'deadlock' => [1213, false],
            'lock wait timeout' => [1205, false],
            'wreck registration timeout' => [1205, true],
        ];
    }

    public function test_resource_discovery_threshold_does_not_drift_across_database_checkpoints(): void
    {
        helm(DiscoveryRepository::class)->saveProgress($this->ship->ownerId(), $this->nodeId, SearchKind::Resources, new SearchProgress(nextWork: 2.0));
        $action = $this->queue($this->ship, ActionType::Survey, ['focus' => 'system']);
        for ($cycle = 0; $cycle < 24; $cycle++) {
            Date::setTestNow($action->deferred_until);
            $action = helm(ActionResolver::class)->resolve($action->id);
        }
        $this->assertSame(ActionStatus::Running, $action->status);
        $this->assertSame(['deposit'], array_column($action->result['discoveries'], 'kind'));
        $this->assertEqualsWithDelta(2.0, helm(DiscoveryRepository::class)->scanWork($this->ship->ownerId(), $this->nodeId, 'resources'), 0.000000001);
    }

    public function test_repeating_mining_checks_shared_depletion_at_each_database_checkpoint(): void
    {
        $this->surveyAll($this->ship);
        $other = $this->tester->haveShip(['ownerId' => 999, 'node_id' => $this->nodeId]);
        $this->surveyAll($other);
        $repo = helm(DiscoveryRepository::class);
        $repo->setRemainingUnits($this->nodeId, 'v1:deposit:1', 25);
        $first = $this->queue($this->ship, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
        $second = $this->queue($other, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
        Date::setTestNow($first->deferred_until);
        $first = helm(ActionResolver::class)->resolve($first->id);
        $second = helm(ActionResolver::class)->resolve($second->id);
        $this->assertSame(ActionStatus::Running, $first->status);
        $this->assertSame(5, (int) $repo->deposit($this->nodeId, 'v1:deposit:1')['remaining_units']);
        $this->assertSame(15, $repo->knownByKey($this->ship->ownerId(), $this->nodeId, 'v1:deposit:1')->details['last_observed_units']);
        $this->assertSame(5, $repo->knownByKey(999, $this->nodeId, 'v1:deposit:1')->details['last_observed_units']);
        Date::setTestNow($first->deferred_until);
        $first = helm(ActionResolver::class)->resolve($first->id);
        $second = helm(ActionResolver::class)->resolve($second->id);
        $this->assertSame(15, $first->result['quantity']);
        $this->assertSame(10, $second->result['quantity']);
        // The second pilot also observed exhaustion despite receiving no ore in this cycle.
        $this->assertSame(0, $repo->knownByKey(999, $this->nodeId, 'v1:deposit:1')->details['last_observed_units']);
        foreach ([$first, $second] as $action) {
            $this->assertSame(ActionStatus::Fulfilled, $action->status);
            $this->assertSame('target_exhausted', $action->result['stop_reason']);
            $this->assertSame(2, $action->result['completed_cycles']);
            $this->assertEquals(4.0, $action->result['spent_power']);
            $this->assertNull($action->deferred_until);
        }
        $this->assertSame(0, (int) $repo->deposit($this->nodeId, 'v1:deposit:1')['remaining_units']);
    }

    public function test_late_batch_resolves_competing_miners_in_deadline_order(): void
    {
        $this->surveyAll($this->ship);
        $other = $this->tester->haveShip(['ownerId' => 999, 'node_id' => $this->nodeId]);
        $this->surveyAll($other);
        $repo = helm(DiscoveryRepository::class);
        $repo->setRemainingUnits($this->nodeId, 'v1:deposit:1', 15);
        $first = $this->queue($this->ship, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
        Date::advanceTestNow(10);
        $second = $this->queue($other, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
        Date::advanceTestNow(120);
        $this->assertSame(2, helm(ActionProcessor::class)->processReady()->processed);
        $actions = helm(ActionRepository::class);
        $this->assertSame(10, $actions->find($first->id)->result['quantity']);
        $this->assertSame(5, $actions->find($second->id)->result['quantity']);
        $this->assertSame(0, (int) $repo->deposit($this->nodeId, 'v1:deposit:1')['remaining_units']);
    }

    public function test_reclaimed_salvage_rolls_back_a_failed_observation_and_transfers_the_module_once(): void
    {
        global $wpdb;
        $owner = $this->ship->ownerId();
        $repo = helm(DiscoveryRepository::class);
        $repo->lockSystem($this->nodeId);
        $wreck = helm(DiscoveryService::class)->record($owner, $this->nodeId, new WreckCandidate('wreck', 'acu_mk1'));
        $wreckId = $wreck->details['ship_id'];
        $inventory = helm(InventoryRepository::class);
        $item = $inventory->findAtLocation(0, LocationType::Ship, $wreckId)[0];
        $action = $this->queue($this->ship, ActionType::Salvage, ['discovery_key' => $wreck->key]);
        Date::setTestNow($action->deferred_until);
        $actions = helm(ActionRepository::class);
        $expired = $actions->claimReady(1)->actions[0];
        Date::advanceTestNow(Action::LEASE_SECONDS + 1);

        // This write follows both the inventory transfer and the change to stripped.
        $target = 'UPDATE ' . Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE) . ' SET ';
        $interrupt = static fn (string $sql): string =>
            str_starts_with(str_replace('`', '', $sql), $target)
                ? "SIGNAL SQLSTATE 'HY000' SET MYSQL_ERRNO = 1205, MESSAGE_TEXT = 'Injected observation failure'"
                : $sql;
        $processor = helm(ActionProcessor::class);
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $interrupt);
        try {
            $this->assertSame(1, $processor->processReady(1)->retried);
        } finally {
            remove_filter('query', $interrupt);
            $wpdb->suppress_errors($previous);
        }

        $pending = $actions->find($action->id);
        $this->assertFalse($actions->releaseForRetry($expired, Date::now()));
        $this->assertEquals($action->result, $pending->result);
        $this->assertSame('salvageable', $repo->wreck($this->nodeId, $wreck->key)['status']);
        $this->assertSame($item->id, $inventory->findAtLocation(0, LocationType::Ship, $wreckId)[0]->id);
        $this->assertSame([], $inventory->findAllCargoAtLocation($owner, LocationType::Ship, $this->ship->postId()));
        $this->assertSame(0, $processor->processReady()->total());

        Date::setTestNow($pending->retry_at);
        $this->assertSame(1, $processor->processReady()->processed);
        $this->assertSame(0, $processor->processReady()->total());
        $saved = $actions->find($action->id);
        $this->assertSame(ActionStatus::Fulfilled, $saved->status);
        $this->assertSame(1, $saved->result['completed_cycles']);
        $this->assertEquals($action->result['spent_power'], $saved->result['spent_power']);
        $this->assertSame([$item->id], array_column($saved->result['items'], 'inventory_id'));
        $cargo = $inventory->findAllCargoAtLocation($owner, LocationType::Ship, $this->ship->postId());
        $this->assertSame([$item->id], array_column($cargo, 'id'));
        $this->assertSame('stripped', $repo->knownByKey($owner, $this->nodeId, $wreck->key)->details['status']);
        $this->assertSame('stripped', $repo->wreck($this->nodeId, $wreck->key)['status']);
    }

    public function test_reclaimed_miner_cannot_repeat_cargo_or_release_the_new_lease(): void
    {
        $this->surveyAll($this->ship);
        $repo = helm(DiscoveryRepository::class);
        $repo->setRemainingUnits($this->nodeId, 'v1:deposit:1', 100);
        $action = $this->queue($this->ship, ActionType::Mine, ['discovery_key' => 'v1:deposit:1']);
        Date::setTestNow($action->deferred_until);
        $actions = helm(ActionRepository::class);
        $old = $actions->claimReady(ActionProcessor::BATCH_SIZE)->actions[0];
        Date::advanceTestNow(301);
        $new = $actions->claimReady(ActionProcessor::BATCH_SIZE)->actions[0];
        $resolver = helm(ActionResolver::class);
        $resolver->resolve($new->id, $new);

        // Stale claims must fail before contending for the new owner's ship.
        $shipLocked = false;
        $observe = static function (string $sql) use (&$shipLocked): string {
            if (str_contains($sql, Schema::table(Schema::TABLE_SHIP_STATE)) && str_contains($sql, 'FOR UPDATE')) {
                $shipLocked = true;
            }

            return $sql;
        };
        add_filter('query', $observe);
        try {
            $resolver->resolve($old->id, $old);
            $this->fail('A reclaimed checkpoint cannot be applied twice.');
        } catch (ClaimLostException) {
            $this->assertFalse($actions->releaseForRetry($old, Date::now()));
            $actions->release($old);
        } finally {
            remove_filter('query', $observe);
        }
        $this->assertFalse($shipLocked);

        $saved = $actions->find($action->id);
        $this->assertEquals($new->processing_at, $saved->processing_at);
        $this->assertSame(10, $saved->result['quantity']);
        $this->assertSame(90, (int) $repo->deposit($this->nodeId, 'v1:deposit:1')['remaining_units']);
        $cargo = helm(InventoryRepository::class)->findAllCargoAtLocation(
            $this->ship->ownerId(),
            LocationType::Ship,
            $this->ship->postId()
        );
        $this->assertSame(10, $cargo[0]->quantity);
    }

    public function test_direct_poll_reaches_a_survey_after_a_full_set_of_unreadable_claims(): void
    {
        global $wpdb;

        $table = Schema::table(Schema::TABLE_SHIP_ACTIONS);
        $blocked = [];
        for ($i = 0; $i < ActionProcessor::BATCH_SIZE; $i++) {
            $this->assertSame(1, $wpdb->insert($table, [
                'ship_post_id' => 100000 + $i,
                'action_type' => 'unreadable',
            ]));
            $blocked[] = (int) $wpdb->insert_id;
        }

        $survey = $this->queue($this->ship, ActionType::Survey);
        Date::setTestNow($survey->deferred_until);
        $actions = helm(ActionRepository::class);
        $this->assertFalse(has_action('helm_process_ready_actions'));

        helm(ActionCommand::class)->run();

        $this->assertSame($blocked, $actions->blockedIds());
        $saved = $actions->find($survey->id);
        $this->assertSame(1, $saved->result['completed_cycles']);
        $this->assertNull($saved->processing_at);
    }

    public function test_scalar_json_does_not_prevent_a_healthy_survey_in_the_same_batch(): void
    {
        global $wpdb;

        $table = Schema::table(Schema::TABLE_SHIP_ACTIONS);
        $blocked = [];
        foreach (['params' => '"bad"', 'runtime_state' => 'false', 'result' => '123'] as $field => $json) {
            $this->assertSame(1, $wpdb->insert($table, [
                'ship_post_id' => 100000 + count($blocked),
                'action_type' => ActionType::Survey->value,
                $field => $json,
            ]));
            $blocked[] = (int) $wpdb->insert_id;
        }

        $survey = $this->queue($this->ship, ActionType::Survey);
        Date::setTestNow($survey->deferred_until);
        $processor = helm(ActionProcessor::class);
        $result = $processor->processReady();
        $actions = helm(ActionRepository::class);

        $this->assertSame(3, $result->failed);
        $this->assertSame(1, $result->processed);
        $this->assertSame($blocked, $actions->blockedIds());
        $this->assertSame(1, $actions->find($survey->id)->result['completed_cycles']);
        $this->assertSame(0, $processor->processReady()->total());
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function failureLocations(): array
    {
        return ['survey checkpoint' => [false], 'ship lock and cleanup' => [true]];
    }

    /** @dataProvider failureLocations */
    public function test_fourth_technical_failure_preserves_earned_work_and_releases_the_ship(bool $shipBusy): void
    {
        global $wpdb;
        $events = $this->tester->fakeEventDispatcher([
            ActionFactory::class,
            ActionResolver::class,
            ActionProcessor::class,
        ]);
        $action = $this->queue($this->ship, ActionType::Survey, ['focus' => 'system']);
        Date::setTestNow($action->deferred_until);
        $actions = helm(ActionRepository::class);
        $processor = helm(ActionProcessor::class);
        $this->assertSame(1, $processor->processReady()->processed);
        $action = $actions->find($action->id);
        $this->assertSame(1, $action->result['completed_cycles']);
        $events->reset();
        Date::setTestNow($action->deferred_until);
        $table = Schema::table($shipBusy ? Schema::TABLE_SHIP_STATE : Schema::TABLE_SYSTEM_SCAN_WORK);
        $interrupt = static fn (string $sql): string =>
            str_contains($sql, "FROM {$table} ") && str_contains($sql, 'FOR UPDATE')
                ? "SIGNAL SQLSTATE 'HY000' SET MYSQL_ERRNO = 1205, MESSAGE_TEXT = 'Injected lock timeout'"
                : $sql;
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $interrupt);
        try {
            foreach ([60, 120, 300] as $attempt => $seconds) {
                $processor->processReady();
                $pending = $actions->find($action->id);
                $this->assertSame($attempt + 1, $pending->attempts);
                $this->assertSame($action->deferred_until->getTimestamp(), $pending->deferred_until->getTimestamp());
                $this->assertSame(Date::now()->getTimestamp() + $seconds, $pending->retry_at->getTimestamp());
                $this->assertFalse($actions->claim($action->id));
                $this->assertSame(0, $events->dispatchedCount());
                $this->assertFalse($actions->resume($action->id));
                Date::advanceTestNow($seconds);
            }
            $result = $processor->processReady();
            if ($shipBusy) {
                $this->assertSame(1, $result->retried);
                $this->assertSame(0, $events->dispatchedCount());
                $this->assertSame([], $actions->blockedIds());
                $this->assertFalse($actions->resume($action->id));
                $pending = $actions->find($action->id);
                $this->assertSame(4, $pending->attempts);
                $this->assertSame(1, $pending->result['completed_cycles']);
                $this->assertFalse($pending->isReady());
                Date::setTestNow($pending->retry_at);
                $this->assertTrue($pending->isReady());
                $this->assertSame(1, $processor->processReady()->retried);
                $this->assertSame(4, $actions->find($action->id)->attempts);
            }
        } finally {
            remove_filter('query', $interrupt);
            $wpdb->suppress_errors($previous);
        }
        if ($shipBusy) {
            // Lose the next cleanup worker and recover its expired lease.
            Date::setTestNow($actions->find($action->id)->retry_at);
            $this->assertTrue($actions->claim($action->id));
            Date::advanceTestNow(Action::LEASE_SECONDS + 1);
            $result = $processor->processReady();
        }
        $this->assertSame(1, $result->failed);
        $saved = $actions->find($action->id);
        $this->assertSame(ActionStatus::Failed, $saved->status);
        $this->assertSame(4, $saved->attempts);
        $this->assertSame(1, $events->dispatchedCount(ShipActionUpdated::class));
        $this->assertSame(1, $events->dispatchedCount(ShipStateUpdated::class));
        $this->assertSame(1, $saved->result['completed_cycles']);
        $this->assertSame($action->result['spent_power'], $saved->result['spent_power']);
        $this->assertSame('Something went wrong. Your ship stopped this action.', $saved->result['error']['message']);
        $this->assertNull($saved->processing_at);
        $this->assertNull($saved->retry_at);
        $this->assertNull(helm(ShipStateRepository::class)->find($this->ship->postId())->current_action_id);
        $this->assertSame([], $actions->blockedIds());
        $this->assertFalse($actions->resume($action->id));
        $this->assertFalse($actions->claim($action->id));
        $this->assertSame(0, $processor->processReady()->total());

        $next = $this->queue($this->ship, ActionType::Survey);
        $this->assertNotSame($action->id, $next->id);
    }

    private function surveyAll(ShipPost $ship): void
    {
        $user = $ship->ownerId();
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
    }

    /** @param array<string, mixed> $params */
    private function queue(ShipPost $ship, ActionType $type, array $params = []): Action
    {
        return helm(ActionFactory::class)->create($ship->postId(), $type, ['node_id' => $this->nodeId, ...$params]);
    }

    /** @param array<string, mixed> $params */
    private function runAction(ShipPost $ship, ActionType $type, array $params = []): Action
    {
        $action = $this->queue($ship, $type, $params);
        Date::setTestNow($action->deferred_until);
        $resolved = helm(ActionResolver::class)->resolve($action->id);
        if ($type === ActionType::Survey && !$resolved->status->isFinalState()) {
            $resolved = helm(ActionCancellation::class)->cancel($resolved->id);
        }
        return $resolved;
    }
}
