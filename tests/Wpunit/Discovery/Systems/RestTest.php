<?php

declare(strict_types=1);

namespace Tests\Wpunit\Discovery\Systems;

use Helm\Abilities\McpServer;
use Helm\Abilities\Support\Schemas;
use Helm\Database\Schema;
use Helm\Discovery\Systems\DiscoveryKind;
use Helm\Discovery\Systems\DiscoveryService;
use Helm\Discovery\Systems\Generation\DepositCandidate;
use Helm\Discovery\Systems\Generation\WreckCandidate;
use Helm\Discovery\Systems\Observation;
use Helm\Discovery\Systems\SearchKind;
use Helm\Generation\ResourceType;
use Helm\ShipLink\ActionFactory;
use Helm\ShipLink\ActionProcessor;
use Helm\ShipLink\ActionResolver;
use Helm\ShipLink\ActionType;
use lucatume\WPBrowser\TestCase\WPRestApiTestCase;
use Tests\Support\WpunitTester;
use WP_REST_Request;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Lib\Date;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Contracts\ActionRepository;
use WP_Error;

/** @property WpunitTester $tester */
class RestTest extends WPRestApiTestCase
{
    public function test_local_and_remote_ships_share_only_their_pilots_recorded_reserves(): void
    {
        $this->tester->haveOrigin();
        $this->tester->fakeEventDispatcher([ActionFactory::class, ActionResolver::class]);
        $node = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'LIVE_ORE']))->id;
        $remote = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'REMOTE_ORE']))->id;
        $repo = helm(DiscoveryRepository::class);
        $service = helm(DiscoveryService::class);
        $ability = wp_get_ability('helm/system-discoveries');
        $ships = [];
        foreach (['miner', 'observer', 'outsider'] as $role) {
            $pilot = self::factory()->user->create(['role' => 'subscriber']);
            $ships[$role] = $this->tester->haveShip(['ownerId' => $pilot, 'node_id' => $node]);
        }
        $ships['remote'] = $this->tester->haveShip(['ownerId' => $ships['miner']->ownerId(), 'node_id' => $remote]);
        $ships['away'] = $this->tester->haveShip(['ownerId' => $ships['observer']->ownerId(), 'node_id' => $remote]);
        $repo->lockSystem($node);
        $repo->ensureDeposit($node, 'known', ResourceType::IronOre->value, 4000);
        $repo->setRemainingUnits($node, 'known', 100);
        $service->rediscover($ships['miner']->ownerId(), $node, SearchKind::Resources, 'known');
        $service->rediscover($ships['observer']->ownerId(), $node, SearchKind::Resources, 'known');
        wp_set_current_user($ships['miner']->ownerId());
        $this->assertRejectedWithoutCharge('helm/mine-deposit', $ships['remote']->postId(), ['node_id' => $node, 'discovery_key' => 'known']);
        $mine = helm(ActionFactory::class)->create($ships['miner']->postId(), ActionType::Mine, [
            'node_id' => $node, 'discovery_key' => 'known', 'quantity' => 10,
        ]);
        foreach ([0 => 100, 3 => 70, 10 => 0] as $cycles => $quantity) {
            if ($cycles > 0) {
                $due = Date::addSeconds($mine->deferred_until, ($cycles - 1) * $mine->result['cycle_seconds']);
                $poll = Date::withTestNow(Date::addSeconds($due, 1), fn () => helm(ActionProcessor::class)->processReady());
                $this->assertSame(1, $poll->processed);
                $this->assertSame(100 - $quantity, helm(ActionRepository::class)->find($mine->id)->result['quantity']);
            }
            foreach ($ships as $role => $ship) {
                wp_set_current_user($ship->ownerId());
                $request = new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/exploration');
                $request->set_param('node_id', $node);
                $data = rest_do_request($request)->get_data();
                $this->assertSame($data, $ability->execute(['ship_id' => $ship->postId(), 'node_id' => $node]));
                $this->assertSame($node, $data['node_id']);
                $local = !in_array($role, ['remote', 'away'], true);
                $this->assertSame($local ? $node : $remote, $data['current_node_id']);
                $this->assertSame($local, isset($data['scans']['system']['retained_work']));
                $this->assertSame($local, isset($data['scans']['system']['salvage_work']));
                if ($role === 'outsider') {
                    $this->assertSame([], $data['discoveries']);
                    continue;
                }
                $this->assertCount(1, $data['discoveries']);
                $details = $data['discoveries'][0]['details'];
                $this->assertSame(4000, $details['initial_units']);
                $this->assertSame(100, $details['remaining_units']);
                $this->assertArrayNotHasKey('current_units', $details);
                $find = $data['discoveries'][0];
                if ($cycles > 0 && $ship->ownerId() === $ships['miner']->ownerId()) {
                    $this->assertSame($quantity, $details['last_observed_units']);
                    $this->assertSame(Date::toString($due), $find['last_observed_at']);
                } else {
                    $this->assertArrayNotHasKey('last_observed_units', $details);
                    $this->assertSame($find['discovered_at'], $find['last_observed_at']);
                }
            }
        }
        wp_set_current_user($ships['observer']->ownerId());
        $this->assertRejectedWithoutCharge('helm/mine-deposit', $ships['observer']->postId(), ['node_id' => $node, 'discovery_key' => 'known']);
    }

    public function test_reading_records_never_checks_shared_stock_or_changes_observations(): void
    {
        $this->tester->haveOrigin();
        $node = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'RESERVE_BATCH']))->id;
        $ship = $this->tester->haveShip(['node_id' => $node]);
        $pilot = $ship->ownerId();
        wp_set_current_user($pilot);
        $repo = helm(DiscoveryRepository::class);
        $repo->lockSystem($node);
        foreach (['active', 'spent'] as $key) {
            helm(DiscoveryService::class)->record($pilot, $node, new DepositCandidate($key, ResourceType::IronOre, 50));
        }
        $repo->setRemainingUnits($node, 'spent', 0);
        $repo->remember($pilot, $node, new Observation('missing', DiscoveryKind::Deposit, 'Iron', ['remaining_units' => 50], Date::now()));
        $before = $repo->known($pilot, $node);
        $queries = 0;
        $count = static function (string $sql) use (&$queries): string {
            if (str_contains($sql, Schema::table(Schema::TABLE_RESOURCE_DEPOSITS))) {
                $queries++;
            }
            return $sql;
        };
        add_filter('query', $count);
        try {
            $response = rest_do_request(new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/exploration'));
        } finally {
            remove_filter('query', $count);
        }
        $this->assertSame(200, $response->get_status());
        $this->assertSame(0, $queries);
        $data = $response->get_data();
        $this->assertSame($data, wp_get_ability('helm/system-discoveries')->execute(['ship_id' => $ship->postId()]));
        $details = array_column($data['discoveries'], 'details', 'key');
        $this->assertSame($details['active'], $details['spent']);
        $this->assertSame(50, $details['spent']['remaining_units']);
        $this->assertSame(['remaining_units' => 50], $details['missing']);
        $this->assertEquals($before, $repo->known($pilot, $node));
    }

    public function test_another_pilot_stripping_a_wreck_prevents_the_first_salvage_charge(): void
    {
        $this->tester->haveOrigin();
        $this->tester->fakeEventDispatcher([ActionFactory::class, ActionResolver::class]);
        $node = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'STALE_WRECK']))->id;
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $observer = self::factory()->user->create(['role' => 'subscriber']);
        $first = $this->tester->haveShip(['ownerId' => $owner, 'node_id' => $node]);
        $second = $this->tester->haveShip(['ownerId' => $observer, 'node_id' => $node]);
        $repo = helm(DiscoveryRepository::class);
        $repo->lockSystem($node);
        $service = helm(DiscoveryService::class);
        $service->record($owner, $node, new WreckCandidate('wreck', 'acu_mk1'));
        $saved = $service->rediscover($observer, $node, SearchKind::Salvage, 'wreck');
        $this->assertSame('salvageable', $saved->details['status']);

        $params = ['node_id' => $node, 'discovery_key' => 'wreck'];
        wp_set_current_user($owner);
        $action = helm(ActionFactory::class)->create($first->postId(), ActionType::Salvage, $params);
        Date::setTestNow($action->deferred_until);
        $resolved = helm(ActionResolver::class)->resolve($action->id);
        $this->assertCount(1, $resolved->result['items']);

        wp_set_current_user($observer);
        $shipId = $second->postId();
        $before = helm(ShipStateRepository::class)->find($shipId)->toArray();
        $count = helm(ActionRepository::class)->count();
        $request = new WP_REST_Request('POST', "/helm/v1/ships/{$shipId}/actions");
        $request->set_param('type', 'salvage');
        $request->set_param('params', $params);
        $response = rest_do_request($request);
        $this->assertSame(422, $response->get_status());
        $this->assertSame('helm.navigation.invalid_target', $response->get_data()['code']);
        $this->assertEquals($before, helm(ShipStateRepository::class)->find($shipId)->toArray());
        $this->assertSame($count, helm(ActionRepository::class)->count());
        $this->assertRejectedWithoutCharge('helm/salvage-wreck', $shipId, $params);
        $this->assertEquals($saved, $repo->knownByKey($observer, $node, 'wreck'));
    }

    /** @param array<string, mixed> $params */
    private function assertRejectedWithoutCharge(string $ability, int $shipId, array $params): void
    {
        $states = helm(ShipStateRepository::class);
        $actions = helm(ActionRepository::class);
        $before = $states->find($shipId)->toArray();
        $count = $actions->count();
        $error = wp_get_ability($ability)->execute(['ship_id' => $shipId, ...$params]);
        $this->assertInstanceOf(WP_Error::class, $error);
        $this->assertSame('helm.navigation.invalid_target', $error->get_error_code());
        $this->assertEquals($before, $states->find($shipId)->toArray());
        $this->assertSame($count, $actions->count());
    }

    /** @dataProvider failedTargetReads */
    public function test_failed_target_lookup_rolls_back_submission_and_reports_a_server_error(string $source, string $ability): void
    {
        global $wpdb;
        $this->tester->haveOrigin();
        $node = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'FAILED_TARGET']))->id;
        $ship = $this->tester->haveShip(['node_id' => $node]);
        wp_set_current_user($ship->ownerId());
        $shipId = $ship->postId();
        $salvage = $ability === 'helm/salvage-wreck';
        $key = $salvage ? 'wreck' : 'ore';
        $params = ['node_id' => $node, 'discovery_key' => $key];
        if ($source !== Schema::TABLE_SYSTEM_KNOWLEDGE) {
            helm(DiscoveryRepository::class)->lockSystem($node);
            $candidate = $salvage
                ? new WreckCandidate($key, 'acu_mk1')
                : new DepositCandidate($key, ResourceType::IronOre, 100);
            helm(DiscoveryService::class)->record($ship->ownerId(), $node, $candidate);
        }
        $request = new WP_REST_Request('POST', "/helm/v1/ships/{$shipId}/actions");
        $request->set_param('type', $salvage ? 'salvage' : 'mine');
        $request->set_param('params', $params);
        $logs = $this->tester->fakeLogging();
        $states = helm(ShipStateRepository::class);
        $before = $states->find($shipId)->toArray();
        $actions = helm(ActionRepository::class);
        $count = $actions->count();
        $table = Schema::table($source);
        $fail = static fn (string $sql): string => str_contains($sql, "FROM {$table}")
            ? "SIGNAL SQLSTATE 'HY000' SET MESSAGE_TEXT = 'Injected target failure'"
            : $sql;
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try {
            $response = rest_do_request($request);
            $error = wp_get_ability($ability)->execute(['ship_id' => $shipId, ...$params]);
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($previous);
        }
        $this->assertSame(500, $response->get_status());
        $this->assertSame('helm.system.exploration_read_failed', $response->get_data()['code']);
        $this->assertStringNotContainsString('Injected target failure', wp_json_encode($response->get_data()));
        $this->assertWPError($error);
        $this->assertSame($response->get_data()['code'], $error->get_error_code());
        $this->assertSame(500, $error->get_error_data()['status']);
        $this->assertSame('Unable to load system records.', $error->get_error_message());
        $toolError = (new McpServer())->formatError($error, [], str_replace('/', '-', $ability));
        $this->assertStringNotContainsString('Injected target failure', $toolError->get_error_message());
        $this->assertEquals($before, $states->find($shipId)->toArray());
        $this->assertSame($count, $actions->count());
        $failures = array_filter($logs->getRecords(), static fn ($log) => ($log->context['event'] ?? '') === 'system.target_read_failed');
        $this->assertCount(2, $failures);
        $operation = $source === Schema::TABLE_SYSTEM_KNOWLEDGE
            ? "read observation {$key} for pilot {$ship->ownerId()} at node {$node}"
            : "read {$source} target {$key} at node {$node}";
        foreach ($failures as $failure) {
            $this->assertSame($shipId, $failure->context['ship_id']);
            $this->assertSame($ship->ownerId(), $failure->context['user_id']);
            $this->assertStringContainsString("{$operation}: Injected target failure", $failure->context['exception']->getMessage());
        }
        $this->assertRejectedWithoutCharge($ability, $shipId, ['node_id' => $node, 'discovery_key' => 'unknown']);
    }

    /** @return array<string, array{string, string}> */
    public static function failedTargetReads(): array
    {
        return [
            'private observation' => [Schema::TABLE_SYSTEM_KNOWLEDGE, 'helm/salvage-wreck'],
            'private deposit observation' => [Schema::TABLE_SYSTEM_KNOWLEDGE, 'helm/mine-deposit'],
            'locked deposit' => [Schema::TABLE_RESOURCE_DEPOSITS, 'helm/mine-deposit'],
            'locked wreck' => [Schema::TABLE_DERELICTS, 'helm/salvage-wreck'],
        ];
    }

    /** @dataProvider surveyConflicts */
    public function test_stale_survey_launch_rolls_back_before_reading_candidate_keys(bool $rejectRead): void
    {
        global $wpdb;
        $this->tester->haveOrigin();
        $node = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'PROTO_TEST']))->id;
        $ship = $this->tester->haveShip(['node_id' => $node]);
        wp_set_current_user($ship->ownerId());
        $id = $ship->postId();
        $params = ['node_id' => $node, 'focus' => 'survey'];
        $request = new WP_REST_Request('POST', "/helm/v1/ships/{$id}/actions");
        $request->set_param('type', 'survey');
        $request->set_param('params', $params);
        $states = helm(ShipStateRepository::class);
        $actions = helm(ActionRepository::class);
        $before = $states->find($id)->toArray();
        $count = $actions->count();
        $repository = helm(DiscoveryRepository::class);
        $repository->addScanWork($ship->ownerId(), $node, 'survey', 0.25);
        $work = Schema::table(Schema::TABLE_SYSTEM_SCAN_WORK);
        $knowledge = Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE);
        $keyReads = 0;
        $stale = static function (string $sql) use ($work, $knowledge, $rejectRead, &$keyReads): string {
            if (str_contains($sql, "FROM {$knowledge}")) {
                $keyReads++;
            }
            if (str_starts_with($sql, "SELECT work FROM {$work} ")) {
                if (!str_ends_with($sql, 'FOR UPDATE')) {
                    return 'SELECT 0';
                }
                if ($rejectRead) {
                    return "SIGNAL SQLSTATE 'HY000' SET MYSQL_ERRNO = 1020, MESSAGE_TEXT = 'Record has changed since last read'";
                }
            }
            return $sql;
        };
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $stale);
        try {
            $response = rest_do_request($request);
            $error = wp_get_ability('helm/survey-system')->execute(['ship_id' => $id, ...$params]);
        } finally {
            remove_filter('query', $stale);
            $wpdb->suppress_errors($previous);
        }
        $this->assertSame(409, $response->get_status());
        $this->assertSame('helm.system.survey_conflict', $response->get_data()['code']);
        $this->assertWPError($error);
        $this->assertSame(409, $error->get_error_data()['status']);
        $this->assertSame($response->get_data()['code'], $error->get_error_code());
        $this->assertSame($response->get_data()['message'], $error->get_error_message());
        $this->assertStringNotContainsString('Record has changed', $error->get_error_message());
        $this->assertSame(0, $keyReads);
        $this->assertSame($count, $actions->count());
        $this->assertEquals($before, $states->find($id)->toArray());
        $this->assertSame(0.25, $repository->scanWork($ship->ownerId(), $node, 'survey'));
        $this->assertSame(201, rest_do_request($request)->get_status());
    }

    /** @return array<string, array{bool}> */
    public static function surveyConflicts(): array
    {
        return ['older snapshot' => [false], 'database rejected stale read' => [true]];
    }

    public function test_survey_key_read_failure_protects_preview_and_launch_without_charging(): void
    {
        global $wpdb;
        $this->tester->haveOrigin();
        $node = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'PROTO_TEST']))->id;
        $ship = $this->tester->haveShip(['node_id' => $node]);
        wp_set_current_user($ship->ownerId());
        $id = $ship->postId();
        $request = new WP_REST_Request('GET', "/helm/v1/ships/{$id}/actions/system-scan-preview");
        $request->set_param('node_id', $node);
        $request->set_param('focus', 'survey');
        $states = helm(ShipStateRepository::class);
        $before = $states->find($id)->toArray();
        $table = Schema::table(Schema::TABLE_SYSTEM_KNOWLEDGE);
        $fail = static fn (string $sql): string => str_starts_with($sql, "SELECT discovery_key FROM {$table}")
            ? "SIGNAL SQLSTATE 'HY000' SET MESSAGE_TEXT = 'Injected survey failure'" : $sql;
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try {
            $response = rest_do_request($request);
            $error = wp_get_ability('helm/survey-system')->execute(['ship_id' => $id, 'node_id' => $node, 'focus' => 'survey']);
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($previous);
        }
        $this->assertSame(500, $response->get_status());
        $this->assertSame('helm.system.exploration_read_failed', $response->get_data()['code']);
        $this->assertStringNotContainsString('Injected survey failure', wp_json_encode($response->get_data()));
        $this->assertWPError($error);
        $this->assertSame($response->get_data()['code'], $error->get_error_code());
        $this->assertSame('Unable to load system records.', $error->get_error_message());
        $this->assertEquals($before, $states->find($id)->toArray());
    }

    public function test_failed_observation_query_logs_context_and_returns_a_safe_error(): void
    {
        global $wpdb;
        $this->tester->haveOrigin();
        $node = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'FAILED_RESERVES']))->id;
        $ship = $this->tester->haveShip(['node_id' => $node]);
        wp_set_current_user($ship->ownerId());
        $request = new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/exploration');
        $request->set_param('node_id', $node);
        $logs = $this->tester->fakeLogging();
        $fail = static fn (string $sql): string => str_contains($sql, 'SELECT discovery_key, observation, discovered_at')
            ? "SIGNAL SQLSTATE 'HY000' SET MESSAGE_TEXT = 'Injected observation failure'"
            : $sql;
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try {
            $response = rest_do_request($request);
            $error = wp_get_ability('helm/system-discoveries')->execute(['ship_id' => $ship->postId()]);
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($previous);
        }
        $this->assertSame(500, $response->get_status());
        $this->assertSame('helm.system.exploration_read_failed', $response->get_data()['code']);
        $this->assertStringNotContainsString('Injected observation failure', wp_json_encode($response->get_data()));

        $this->assertWPError($error);
        $this->assertSame($response->get_data()['code'], $error->get_error_code());
        $this->assertSame('Unable to load system records.', $error->get_error_message());
        $this->assertSame(['status' => 500], $error->get_error_data());
        $toolError = (new McpServer())->formatError($error, [], 'helm-system-discoveries');
        $this->assertStringNotContainsString('Injected observation failure', $toolError->get_error_message());

        $this->assertCount(2, $logs->getRecords());
        foreach ($logs->getRecords() as $record) {
            $context = $record->context;
            $this->assertSame('system.exploration_read_failed', $context['event']);
            $this->assertSame($ship->postId(), $context['ship_id']);
            $this->assertSame($node, $context['node_id']);
            $this->assertSame($ship->ownerId(), $context['user_id']);
            $this->assertStringContainsString("read observations for pilot {$ship->ownerId()} at node {$node}: Injected observation failure", $context['exception']->getMessage());
        }
    }

    public function test_discoveries_endpoint_requires_ownership_and_does_not_reveal_another_pilots_knowledge(): void
    {
        $this->tester->haveOrigin();
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $other = self::factory()->user->create(['role' => 'subscriber']);
        $star = $this->tester->haveStar(['id' => 'REST_PROTO']);
        $nodeId = $this->tester->getNodeForStar($star)->id;
        $ship = $this->tester->haveShip(['ownerId' => $owner, 'node_id' => $nodeId]);
        $otherShip = $this->tester->haveShip(['ownerId' => $other, 'node_id' => $nodeId]);
        $this->tester->fakeEventDispatcher([ActionFactory::class, ActionResolver::class]);
        $request = new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/exploration');
        $ability = wp_get_ability('helm/system-discoveries');
        $input = ['ship_id' => $ship->postId(), 'node_id' => $nodeId];
        wp_set_current_user(0);
        $this->assertSame('rest_not_logged_in', $ability->check_permissions($input)->get_error_code());
        $this->assertSame(401, rest_do_request($request)->get_status());
        wp_set_current_user($other);
        $this->assertSame(403, rest_do_request($request)->get_status());
        $this->assertSame('rest_forbidden', $ability->check_permissions($input)->get_error_code());
        wp_set_current_user($owner);
        $response = rest_do_request($request);
        $this->assertSame([], $response->get_data()['discoveries']);
        $this->assertSame('private, no-store', $response->get_headers()['Cache-Control']);
        $action = helm(ActionFactory::class)->create($ship->postId(), ActionType::Survey, ['node_id' => $nodeId]);
        helm(DiscoveryRepository::class)->addScanWork($owner, $nodeId, 'survey', 1.0);
        Date::withTestNow($action->deferred_until, fn () => helm(ActionResolver::class)->resolve($action->id));
        $data = rest_do_request($request)->get_data();
        $this->assertNotEmpty($data['discoveries']);
        $this->assertSame($data, $ability->execute($input));
        $this->assertTrue(rest_validate_value_from_schema($data, Schemas::systemExploration()));
        wp_set_current_user($other);
        $otherRequest = new WP_REST_Request('GET', '/helm/v1/ships/' . $otherShip->postId() . '/exploration');
        $this->assertSame([], rest_do_request($otherRequest)->get_data()['discoveries']);
        $this->assertSame([], $ability->execute(['ship_id' => $otherShip->postId()])['discoveries']);
    }

    public function test_read_only_quotes_match_action_launch_without_creating_state_or_actions(): void
    {
        $this->tester->haveOrigin();
        $star = $this->tester->haveStar(['id' => 'QUOTE_REVIEW']);
        $nodeId = $this->tester->getNodeForStar($star)->id;
        $ship = $this->tester->haveShip(['node_id' => $nodeId]);
        wp_set_current_user($ship->ownerId());
        $stateRepository = helm(ShipStateRepository::class);
        $stateBefore = $stateRepository->find($ship->postId())->toArray();
        $request = new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/exploration');
        $data = rest_do_request($request)->get_data();
        $this->assertEquals($stateBefore, $stateRepository->find($ship->postId())->toArray());
        $this->assertSame([], $data['discoveries']);
        $this->assertSame(10, $data['operations']['mine']['max_quantity']);
        $action = helm(ActionFactory::class)->create($ship->postId(), ActionType::Survey, ['node_id' => $nodeId]);
        foreach ($data['operations']['survey'] as $key => $value) {
            $this->assertSame($value, $action->result[$key]);
        }
        $this->assertCount(2, $data['scans']);
        $this->assertArrayNotHasKey('duration_seconds', $data['scans']['survey']);
    }

    public function test_empty_structure_needs_one_powered_checkpoint_and_cannot_be_charged_again(): void
    {
        $this->tester->haveOrigin();
        $star = $this->tester->haveStar(['id' => 'EMPTY_6', 'spectralType' => 'B2V']);
        $node = $this->tester->getNodeForStar($star)->id;
        $ship = $this->tester->haveShip(['node_id' => $node]);
        wp_set_current_user($ship->ownerId());
        $params = ['node_id' => $node, 'focus' => 'survey'];
        $action = helm(ActionFactory::class)->create($ship->postId(), ActionType::Survey, $params);
        $this->assertSame(0, $action->result['survey_total']);
        $this->assertFalse($action->result['survey_complete']);
        $resolved = Date::withTestNow($action->deferred_until, fn () => helm(ActionResolver::class)->resolve($action->id));
        $this->assertSame(1, $resolved->result['completed_cycles']);
        $this->assertGreaterThan(0, $resolved->result['spent_power']);
        $this->assertTrue($resolved->result['survey_complete']);
        $this->assertSame([], $resolved->result['discoveries']);
        $records = wp_get_ability('helm/system-discoveries')->execute(['ship_id' => $ship->postId(), 'node_id' => $node]);
        $this->assertTrue($records['survey_complete']);
        $this->assertRejectedWithoutCharge('helm/survey-system', $ship->postId(), $params);
    }

    public function test_survey_completion_is_private_and_does_not_reveal_hidden_points_of_interest(): void
    {
        $this->tester->haveOrigin();
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $other = self::factory()->user->create(['role' => 'subscriber']);
        $star = $this->tester->haveStar(['id' => 'REST_SURVEY_COMPLETE']);
        $node = $this->tester->getNodeForStar($star)->id;
        $ship = $this->tester->haveShip(['ownerId' => $owner, 'node_id' => $node]);
        $otherShip = $this->tester->haveShip(['ownerId' => $other, 'node_id' => $node]);
        wp_set_current_user($owner);
        $request = new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/exploration');
        $this->assertFalse(rest_do_request($request)->get_data()['survey_complete']);
        helm(DiscoveryRepository::class)->addScanWork($owner, $node, 'survey', 20.0);
        $action = helm(ActionFactory::class)->create($ship->postId(), ActionType::Survey, ['node_id' => $node]);
        $due = $action->deferred_until;
        $resolved = Date::withTestNow(Date::addSeconds($due, 7200), fn () => helm(ActionResolver::class)->resolve($action->id));
        $this->assertSame($due->getTimestamp(), $resolved->deferred_until->getTimestamp());
        $stored = helm(ActionRepository::class)->find($action->id);
        $this->assertSame($due->getTimestamp(), $stored->deferred_until->getTimestamp());
        $data = rest_do_request($request)->get_data();
        $this->assertTrue($data['survey_complete']);
        $this->assertRejectedWithoutCharge('helm/survey-system', $ship->postId(), ['node_id' => $node, 'focus' => 'survey']);
        $this->assertSame([Date::toString($due)], array_unique(array_column($data['discoveries'], 'discovered_at')));
        foreach ($data['discoveries'] as $find) {
            $this->assertContains($find['kind'], ['planet', 'belt']);
        }
        wp_set_current_user($other);
        $otherRequest = new WP_REST_Request('GET', '/helm/v1/ships/' . $otherShip->postId() . '/exploration');
        $this->assertFalse(rest_do_request($otherRequest)->get_data()['survey_complete']);
    }

    public function test_scan_preview_matches_launch_and_does_not_create_or_mutate_an_action(): void
    {
        $this->tester->haveOrigin();
        $star = $this->tester->haveStar(['id' => 'SYSTEM_PREVIEW']);
        $node = $this->tester->getNodeForStar($star)->id;
        $ship = $this->tester->haveShip(['node_id' => $node]);
        wp_set_current_user($ship->ownerId());
        $records = helm(DiscoveryRepository::class);
        $records->addScanWork($ship->ownerId(), $node, 'system', 4.0);
        $records->addScanWork($ship->ownerId(), $node, 'resources', 2.5);
        $records->addScanWork($ship->ownerId(), $node, 'salvage', 1.5);
        $states = helm(ShipStateRepository::class);
        $before = $states->find($ship->postId())->toArray();
        $actions = helm(ActionRepository::class);
        $count = $actions->count();
        $request = new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/actions/system-scan-preview');
        $request->set_param('node_id', $node);
        $request->set_param('focus', 'system');
        $response = rest_do_request($request);
        $this->assertSame(200, $response->get_status());
        $this->assertSame('private, no-store', $response->get_headers()['Cache-Control']);
        $preview = $response->get_data();
        $this->assertSame($count, $actions->count());
        $this->assertEquals($before, $states->find($ship->postId())->toArray());
        $read = wp_get_ability('helm/system-discoveries')->execute(['ship_id' => $ship->postId()]);
        $quote = $read['scans']['system'];
        $this->assertEquals(2.5, $quote['resource_work']);
        $this->assertEquals(1.5, $quote['salvage_work']);
        $this->assertSame(array_diff_key($preview, array_flip(['node_id', 'focus', 'survey_complete'])), $quote);
        $this->assertArrayNotHasKey('next_work', $quote);
        $this->assertEquals(4.0, $preview['retained_work']);
        $this->assertEquals(100.0, $preview['initial_power']);
        $action = helm(ActionFactory::class)->create($ship->postId(), ActionType::Survey, ['node_id' => $node, 'focus' => 'system']);
        foreach (['continuous', 'sustained', 'endurance_seconds', 'cycle_seconds', 'work_per_hour', 'power_per_hour', 'resource_rate', 'salvage_rate', 'resource_work', 'salvage_work'] as $field) {
            $this->assertSame($preview[$field], $action->result[$field]);
        }
    }

    public function test_scan_preview_requires_owner_and_the_actual_system(): void
    {
        $this->tester->haveOrigin();
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $other = self::factory()->user->create(['role' => 'subscriber']);
        $star = $this->tester->haveStar(['id' => 'SYSTEM_PREVIEW_PERMISSIONS']);
        $node = $this->tester->getNodeForStar($star)->id;
        $ship = $this->tester->haveShip(['ownerId' => $owner, 'node_id' => $node]);
        $request = new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/actions/system-scan-preview');
        $request->set_param('node_id', $node + 1);
        wp_set_current_user($other);
        $this->assertSame(403, rest_do_request($request)->get_status());
        wp_set_current_user($owner);
        $this->assertSame(422, rest_do_request($request)->get_status());
        $request->set_param('node_id', $node);
        $request->set_param('focus', 'mine');
        $this->assertSame(400, rest_do_request($request)->get_status());
    }

    public function test_ability_submission_uses_real_ship_actions_and_rejects_busy_ship(): void
    {
        $this->tester->haveOrigin();
        $star = $this->tester->haveStar(['id' => 'ABILITY_PROTO']);
        $nodeId = $this->tester->getNodeForStar($star)->id;
        $ship = $this->tester->haveShip(['node_id' => $nodeId]);
        wp_set_current_user($ship->ownerId());
        $ability = wp_get_ability('helm/survey-system');
        $input = ['ship_id' => $ship->postId(), 'node_id' => $nodeId];
        $this->assertTrue($ability->check_permissions($input));
        $action = $ability->execute($input);
        $this->assertIsArray($action);
        $this->assertSame('survey', $action['type']);
        $this->assertSame('pending', $action['status']);
        $this->assertArrayNotHasKey('runtime_state', $action);
        $this->assertInstanceOf(WP_Error::class, $ability->execute($input));
    }
}
