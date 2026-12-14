<?php

declare(strict_types=1);

namespace Tests\Wpunit\Discovery\Systems;

use Helm\Database\Schema;
use Helm\Discovery\Systems\Contracts\SystemCatalog;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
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
use Helm\Celestials\CelestialService;
use Helm\Origin\Origin;
use Helm\Simulation\Environment;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\NodeType;
use Helm\Simulation\Simulation;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\ActionCancellation;
use wpdb;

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

    public function test_database_and_memory_catalog_adapters_produce_the_same_system_contents(): void
    {
        $production = helm(SystemCatalog::class)->candidates($this->nodeId);
        $star = helm(CelestialService::class)->getStarAtNode($this->nodeId)->toStar();
        $seed = helm(Origin::class)->config()->masterSeed;
        $container = Environment::create($seed);
        $node = $container->get(NodeRepository::class)->create(0.0, 0.0, 0.0, NodeType::System);
        $container->get(Simulation::class)->setSystem($node->id, $star);
        $this->assertSame($production, $container->get(SystemCatalog::class)->candidates($node->id));
    }

    public function test_seed_is_stable_and_getting_knowledge_does_not_reveal_candidates(): void
    {
        $catalog = helm(SystemCatalog::class);
        $this->assertSame($catalog->candidates($this->nodeId), $catalog->candidates($this->nodeId));
        $this->assertSame([], helm(DiscoveryRepository::class)->known($this->ship->ownerId(), $this->nodeId));
        $this->assertSame([], helm(DiscoveryRepository::class)->known(999, $this->nodeId));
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
        $wrecks = array_values(array_filter($first, fn ($find) => $find['kind'] === 'wreck'));
        $otherWrecks = array_values(array_filter($second, fn ($find) => $find['kind'] === 'wreck'));
        $this->assertSame($wrecks[0]['details']['ship_id'], $otherWrecks[0]['details']['ship_id']);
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
        $repeat = $this->runAction($this->ship, ActionType::Survey);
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
        $observation = array_values(array_filter($known, fn ($find) => $find['kind'] === 'wreck'))[0];
        $this->assertSame('salvageable', $observation['details']['status']);
        $empty = helm(ActionResolver::class)->resolve($second->id);
        $this->assertSame([], $empty->result['items']);
        $known = helm(DiscoveryRepository::class)->known(999, $this->nodeId);
        $observation = array_values(array_filter($known, fn ($find) => $find['kind'] === 'wreck'))[0];
        $this->assertSame('stripped', $observation['details']['status']);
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
        $params = $type === ActionType::Survey ? ['focus' => 'resources'] : ['discovery_key' => 'v1:wreck:1'];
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
        $state->node_id = $this->nodeId + 1;
        $states->update($state);
        try {
            helm(ActionResolver::class)->resolve($action->id);
            $this->fail('A moved ship must not survey the old system.');
        } catch (ActionException $error) {
            $this->assertStringContainsString('no longer', $error->getMessage());
        }
        $this->assertSame([], helm(DiscoveryRepository::class)->known($this->ship->ownerId(), $this->nodeId));
    }

    public function test_overlapping_first_scan_work_in_different_systems(): void
    {
        global $wpdb;
        $original = $wpdb;
        $first = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $second = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $work = helm(DiscoveryRepository::class);
        $pilot = random_int(1000000, 2000000);
        $table = Schema::table(Schema::TABLE_SYSTEM_SCAN_WORK);
        // Enter the other session just before the first session's INSERT reaches InnoDB.
        $overlapped = false;
        $overlap = static function (string $query) use ($second, $first, $table, $work, $pilot, &$overlapped): string {
            global $wpdb;
            if (!$overlapped && str_starts_with($query, "INSERT INTO {$table} ")) {
                $overlapped = true;
                $wpdb = $second;
                try {
                    $work->addScanWork($pilot + 1, 2, 'resources', 0.5);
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
            $this->assertSame(0.25, $work->addScanWork($pilot, 1, 'resources', 0.25));
            $this->assertTrue($overlapped);
            $this->assertSame(0.5, $work->addScanWork($pilot, 1, 'resources', 0.25));
            $wpdb = $second;
            $this->assertSame(0.5, $work->scanWork($pilot + 1, 2, 'resources'));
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
    public function test_contended_scan_retries_the_same_checkpoint_once(int $errno): void
    {
        global $wpdb;
        $action = $this->queue($this->ship, ActionType::Survey, ['focus' => 'resources']);
        Date::setTestNow($action->deferred_until);
        $processor = helm(ActionProcessor::class);
        $table = Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE);
        // Fail the current read after retained work has already been incremented.
        $interrupt = static fn (string $sql): string =>
            str_contains($sql, "FROM {$table} ") && str_ends_with($sql, 'FOR UPDATE')
                ? "SIGNAL SQLSTATE 'HY000' SET MYSQL_ERRNO = {$errno}, MESSAGE_TEXT = 'Injected checkpoint conflict'"
                : $sql;
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $interrupt);
        try {
            $this->assertSame(0, $processor->processReady()->total());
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
        $work = helm(DiscoveryRepository::class);
        $this->assertSame(0.0, $work->scanWork($this->ship->ownerId(), $this->nodeId, 'resources'));

        $this->assertSame(1, $processor->processReady()->processed);
        $this->assertSame(0, $processor->processReady()->total());
        $result = $actions->find($action->id)->result;
        $hours = $action->result['cycle_seconds'] / 3600;
        $this->assertSame(1, $result['completed_cycles']);
        $this->assertEqualsWithDelta($action->result['power_per_hour'] * $hours, $result['spent_power'], 1e-9);
        $this->assertEqualsWithDelta($action->result['work_per_hour'] * $hours, $work->scanWork($this->ship->ownerId(), $this->nodeId, 'resources'), 1e-9);
    }

    /** @return array<string, array{int}> */
    public static function transientLockErrors(): array
    {
        return ['deadlock' => [1213], 'lock wait timeout' => [1205]];
    }

    public function test_resource_discovery_threshold_does_not_drift_across_database_checkpoints(): void
    {
        $action = $this->queue($this->ship, ActionType::Survey, ['focus' => 'resources']);
        for ($cycle = 0; $cycle < 24; $cycle++) {
            Date::setTestNow($action->deferred_until);
            $action = helm(ActionResolver::class)->resolve($action->id);
        }
        $this->assertSame(ActionStatus::Running, $action->status);
        $this->assertSame(['v1:deposit:1'], array_column($action->result['discoveries'], 'key'));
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
        Date::setTestNow($first->deferred_until);
        $first = helm(ActionResolver::class)->resolve($first->id);
        $second = helm(ActionResolver::class)->resolve($second->id);
        $this->assertSame(15, $first->result['quantity']);
        $this->assertSame(10, $second->result['quantity']);
        foreach ([$first, $second] as $action) {
            $this->assertSame(ActionStatus::Fulfilled, $action->status);
            $this->assertSame('target_exhausted', $action->result['stop_reason']);
            $this->assertSame(2, $action->result['completed_cycles']);
            $this->assertEquals(4.0, $action->result['spent_power']);
            $this->assertNull($action->deferred_until);
        }
        $this->assertSame(0, (int) $repo->deposit($this->nodeId, 'v1:deposit:1')['remaining_units']);
    }

    private function surveyAll(ShipPost $ship): void
    {
        foreach (['survey', 'resources', 'salvage'] as $focus) {
            helm(DiscoveryRepository::class)->addScanWork($ship->ownerId(), $this->nodeId, $focus, 20.0);
            $this->runAction($ship, ActionType::Survey, ['focus' => $focus]);
        }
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
