<?php

declare(strict_types=1);

namespace Tests\Wpunit\Discovery\Systems;

use Helm\Abilities\McpServer;
use Helm\Abilities\Support\Schemas;
use Helm\Database\Schema;
use Helm\Discovery\Systems\DiscoveryService;
use Helm\Discovery\Systems\Generation\DepositCandidate;
use Helm\Discovery\Systems\SearchKind;
use Helm\Generation\ResourceType;
use Helm\ShipLink\ActionFactory;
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
    public function test_known_deposit_reserves_are_current_but_observations_are_historical(): void
    {
        $this->tester->haveOrigin();
        $node = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'LIVE_ORE']))->id;
        $repo = helm(DiscoveryRepository::class);
        $service = helm(DiscoveryService::class);
        $ability = wp_get_ability('helm/system-discoveries');
        $ships = [];
        for ($i = 0; $i < 3; $i++) {
            $pilot = self::factory()->user->create(['role' => 'subscriber']);
            $ships[] = $this->tester->haveShip(['ownerId' => $pilot, 'node_id' => $node]);
        }
        $repo->lockSystem($node);
        $service->record($ships[0]->ownerId(), $node, new DepositCandidate('known', ResourceType::IronOre, 100));
        $service->rediscover($ships[1]->ownerId(), $node, SearchKind::Resources, 'known');
        foreach ([100, 70, 0] as $quantity) {
            $repo->setRemainingUnits($node, 'known', $quantity);
            foreach ($ships as $index => $ship) {
                wp_set_current_user($ship->ownerId());
                $request = new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/exploration');
                $data = rest_do_request($request)->get_data();
                $this->assertSame($data, $ability->execute(['ship_id' => $ship->postId()]));
                if ($index === 2) {
                    $this->assertSame([], $data['discoveries']);
                    continue;
                }
                $details = $data['discoveries'][0]['details'];
                $this->assertSame(100, $details['remaining_units']);
                $this->assertSame($quantity, $details['current_units']);
            }
        }
        wp_set_current_user($ships[1]->ownerId());
        $this->assertRejectedWithoutCharge('helm/mine-deposit', $ships[1]->postId(), ['node_id' => $node, 'discovery_key' => 'known']);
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
        $params = ['node_id' => $node, 'discovery_key' => 'ore'];
        if ($source === Schema::TABLE_RESOURCE_DEPOSITS) {
            $repository = helm(DiscoveryRepository::class);
            $repository->lockSystem($node);
            helm(DiscoveryService::class)->record($ship->ownerId(), $node, new DepositCandidate('ore', ResourceType::IronOre, 100));
        }
        $request = new WP_REST_Request('POST', "/helm/v1/ships/{$shipId}/actions");
        $request->set_param('type', 'mine');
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
        $operation = $source === Schema::TABLE_RESOURCE_DEPOSITS
            ? "read {$source} target ore at node {$node}"
            : "read observation ore for pilot {$ship->ownerId()} at node {$node}";
        foreach ($failures as $failure) {
            $this->assertSame($shipId, $failure->context['ship_id']);
            $this->assertSame($ship->ownerId(), $failure->context['user_id']);
            $this->assertStringContainsString("{$operation}: Injected target failure", $failure->context['exception']->getMessage());
        }
        $this->assertRejectedWithoutCharge('helm/mine-deposit', $shipId, ['node_id' => $node, 'discovery_key' => 'unknown']);
    }

    /** @return array<string, array{string, string}> */
    public static function failedTargetReads(): array
    {
        return [
            'private observation' => [Schema::TABLE_SYSTEM_KNOWLEDGE, 'helm/salvage-wreck'],
            'locked deposit' => [Schema::TABLE_RESOURCE_DEPOSITS, 'helm/mine-deposit'],
        ];
    }

    public function test_failed_reserve_query_logs_context_and_returns_a_safe_error(): void
    {
        global $wpdb;
        $this->tester->haveOrigin();
        $node = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'FAILED_RESERVES']))->id;
        $ship = $this->tester->haveShip(['node_id' => $node]);
        wp_set_current_user($ship->ownerId());
        $request = new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/exploration');
        $request->set_param('node_id', $node);
        $logs = $this->tester->fakeLogging();
        $fail = static fn (string $sql): string => str_contains($sql, 'SELECT d.discovery_key, d.remaining_units')
            ? "SIGNAL SQLSTATE 'HY000' SET MESSAGE_TEXT = 'Injected reserve failure'"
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
        $this->assertStringNotContainsString('Injected reserve failure', wp_json_encode($response->get_data()));

        $this->assertWPError($error);
        $this->assertSame($response->get_data()['code'], $error->get_error_code());
        $this->assertSame('Unable to load system records.', $error->get_error_message());
        $this->assertSame(['status' => 500], $error->get_error_data());
        $toolError = (new McpServer())->formatError($error, [], 'helm-system-discoveries');
        $this->assertStringNotContainsString('Injected reserve failure', $toolError->get_error_message());

        $this->assertCount(2, $logs->getRecords());
        foreach ($logs->getRecords() as $record) {
            $context = $record->context;
            $this->assertSame('system.exploration_read_failed', $context['event']);
            $this->assertSame($ship->postId(), $context['ship_id']);
            $this->assertSame($node, $context['node_id']);
            $this->assertSame($ship->ownerId(), $context['user_id']);
            $this->assertStringContainsString("read reserves for pilot {$ship->ownerId()} at node {$node}: Injected reserve failure", $context['exception']->getMessage());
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
        helm(DiscoveryRepository::class)->addScanWork($ship->ownerId(), $node, 'system', 4.0);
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
        $this->assertEquals(4.0, $preview['retained_work']);
        $this->assertEquals(100.0, $preview['initial_power']);
        $action = helm(ActionFactory::class)->create($ship->postId(), ActionType::Survey, ['node_id' => $node, 'focus' => 'system']);
        foreach (['continuous', 'cycle_seconds', 'work_per_hour', 'power_per_hour', 'resource_rate', 'salvage_rate', 'resource_work', 'salvage_work'] as $field) {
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
