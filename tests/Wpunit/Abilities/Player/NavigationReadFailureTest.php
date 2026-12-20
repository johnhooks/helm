<?php

declare(strict_types=1);

namespace Tests\Wpunit\Abilities\Player;

use Helm\Core\ErrorCode;
use Helm\Database\QueryFailure;
use Helm\Lib\Date;
use Helm\Navigation\Contracts\EdgeRepository;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\Contracts\RandomSource;
use Helm\Navigation\Contracts\UserEdgeRepository;
use Helm\Simulation\SimulationRandomSource;
use Helm\ShipLog\VisitHistory;
use Helm\ShipLink\ActionProcessor;
use Helm\ShipLink\Actions\ScanRoute\RuntimeState;
use Helm\ShipLink\Actions\ScanRoute\StopReason;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Models\Action;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;
use WP_REST_Request;

/** @property WpunitTester $tester */
class NavigationReadFailureTest extends WPTestCase
{
    private int $ship;
    private int $origin;
    private int $target;

    public function set_up(): void
    {
        parent::set_up();
        $this->tester->haveOrigin();
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $this->origin = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'FROM', 'distanceLy' => 0.0]))->id;
        $this->target = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'TO', 'distanceLy' => 1.0]))->id;
        $this->ship = $this->tester->haveShip(['ownerId' => $owner, 'node_id' => $this->origin])->postId();
        wp_set_current_user($owner);
    }

    public function test_worker_retries_an_unreadable_ship_without_spending_power(): void
    {
        $this->checkWorkerRetry("WHERE s.ship_post_id = {$this->ship}");
    }

    public function test_worker_retries_an_unreadable_loadout_without_spending_power(): void
    {
        $this->checkWorkerRetry('i.id AS i_id');
    }

    private function checkWorkerRetry(string $fragment): void
    {
        Date::withTestNow(Date::now(), function () use ($fragment): void {
            $actions = helm(ActionRepository::class);
            $states = helm(ShipStateRepository::class);
            $input = ['ship_id' => $this->ship];
            $scan = wp_get_ability('helm/scan-route')->execute($input + ['target_node_id' => $this->target]);
            $before = $states->find($this->ship);
            $systems = rest_do_request("/helm/v1/ships/{$this->ship}/systems")->get_data();
            $deadline = $actions->find($scan['id'])->deferred_until;
            Date::setTestNow($deadline);
            $worker = helm(ActionProcessor::class);
            $this->failRead($fragment, function () use ($worker, $input): void {
                $this->assertFailure(new WP_REST_Request('GET', "/helm/v1/ships/{$this->ship}"), ErrorCode::ShipReadFailed);
                $this->assertFailure($this->ability('inspect-ship', $input), ErrorCode::ShipReadFailed);
                $this->assertSame(1, $worker->processReady()->retried);
            });

            $this->assertEquals($before, $states->find($this->ship));
            $this->assertSame($systems, rest_do_request("/helm/v1/ships/{$this->ship}/systems")->get_data());
            $retry = $actions->find($scan['id']);
            $this->assertEquals($deadline, $retry->deferred_until);
            $this->assertSame(0, $retry->runtime_state['completed']);
            Date::setTestNow($retry->retry_at);
            $this->assertSame(1, $worker->processReady()->processed);
            $resolved = $actions->find($scan['id']);
            $this->assertSame(1, $resolved->runtime_state['completed']);
        });
    }

    public function test_missing_location_retries_the_checkpoint_without_spending_power_or_moving(): void
    {
        Date::withTestNow(Date::now(), function (): void {
            $scan = wp_get_ability('helm/scan-route')->execute(['ship_id' => $this->ship, 'target_node_id' => $this->target]);
            $states = helm(ShipStateRepository::class);
            $actions = helm(ActionRepository::class);
            $states->updateNodeId($this->ship, null);
            $before = $states->find($this->ship);
            Date::setTestNow($actions->find($scan['id'])->deferred_until);
            $this->assertSame(1, helm(ActionProcessor::class)->processReady()->retried);
            $this->assertEquals($before, $states->find($this->ship));
            $this->assertSame(0, $actions->find($scan['id'])->runtime_state['completed']);
        });
    }

    public function test_a_dangling_position_cannot_be_used_as_a_scan_origin(): void
    {
        $states = helm(ShipStateRepository::class);
        $states->updateNodeId($this->ship, 99999999);
        $this->assertFailure($this->ability('list-scan-targets', ['ship_id' => $this->ship]), ErrorCode::ShipNoPosition);
        $this->assertSame(99999999, $states->find($this->ship)->node_id);
    }

    public function test_failed_state_read_rejects_scan_previews_without_replacing_state(): void
    {
        $states = helm(ShipStateRepository::class);
        $before = $states->find($this->ship);
        $this->failRead("WHERE s.ship_post_id = {$this->ship}", function (): void {
            $this->assertScanFailures(ErrorCode::ShipReadFailed);
        });
        $this->assertEquals($before, $states->find($this->ship));
        $this->assertSame([], helm(ActionRepository::class)->findForShip($this->ship));
    }

    public function test_missing_state_or_position_is_never_recreated_by_a_request(): void
    {
        $states = helm(ShipStateRepository::class);
        $path = "/helm/v1/ships/{$this->ship}";
        $input = ['ship_id' => $this->ship];
        foreach ([ErrorCode::ShipNoPosition, ErrorCode::ShipInvalidState] as $code) {
            if ($code === ErrorCode::ShipNoPosition) {
                $states->updateNodeId($this->ship, null);
            } else {
                $states->delete($this->ship);
            }
            $before = $states->find($this->ship);
            $preview = new WP_REST_Request('GET', $path . '/actions/scan-preview');
            $preview->set_query_params(['target_node_id' => $this->target]);
            foreach (
                [
                    $preview,
                    new WP_REST_Request('GET', $path),
                    new WP_REST_Request('GET', $path . '/loadout'),
                    $this->ability('list-scan-targets', $input),
                    $this->ability('inspect-ship', $input),
                    $this->ability('inspect-loadout', $input),
                    $this->ability('plan-route', $input + ['target_node_id' => $this->target]),
                    $this->ability('preview-route-scan', $input + ['target_node_id' => $this->target]),
                    $this->ability('scan-route', $input + ['target_node_id' => $this->target], 'POST'),
                ] as $request
            ) {
                $this->assertFailure($request, $code);
            }
            $this->assertEquals($before, $states->find($this->ship));
            $this->assertSame([], helm(ActionRepository::class)->findForShip($this->ship));
        }
    }

    public function test_fitted_query_failure_cannot_look_like_an_empty_loadout(): void
    {
        $path = "/helm/v1/ships/{$this->ship}";
        $this->failRead('SELECT i.id, i.product_id, i.slot', function () use ($path): void {
            $this->assertFailure(new WP_REST_Request('GET', $path . '/systems'), ErrorCode::ShipReadFailed);
            $data = rest_get_server()->response_to_data(rest_do_request($path), ['helm:systems']);
            $this->assertSame(ErrorCode::ShipReadFailed->code(), $data['_embedded']['helm:systems'][0]['code']);
            $this->assertStringNotContainsString('helm_test_missing_column', wp_json_encode($data));
        });
        $this->failRead('i.id AS i_id', function () use ($path): void {
            $this->assertFailure(new WP_REST_Request('GET', $path), ErrorCode::ShipReadFailed);
            $this->assertFailure($this->ability('inspect-ship', ['ship_id' => $this->ship]), ErrorCode::ShipReadFailed);
            $this->assertFailure($this->ability('scan-route', ['ship_id' => $this->ship, 'target_node_id' => $this->target], 'POST'), ErrorCode::ShipReadFailed);
        });
        $this->assertCount(5, rest_do_request($path . '/systems')->get_data());
        $this->assertNull(helm(ShipStateRepository::class)->find($this->ship)->current_action_id);
    }

    public function test_unreachable_and_missing_targets_remain_distinct_from_query_failures(): void
    {
        global $wpdb;
        $plan = ['ship_id' => $this->ship, 'target_node_id' => $this->target];
        $response = rest_do_request($this->ability('plan-route', $plan));
        $this->assertSame(200, $response->get_status());
        $this->assertFalse($response->get_data()['reachable']);
        $invalid = ['ship_id' => $this->ship, 'target_node_id' => 99999999];
        $response = rest_do_request($this->ability('plan-route', $invalid));
        $this->assertSame(422, $response->get_status());
        $this->assertSame(ErrorCode::NavigationInvalidTarget->code(), $response->get_data()['code']);
        $this->assertSame(99999999, $response->get_data()['data']['node_id']);
        $this->assertNull(helm(NodeRepository::class)->get(99999999));
        $this->failRead("helm_nav_nodes` WHERE id = {$this->target}", function () use ($plan): void {
            $this->assertFailure($this->ability('plan-route', $plan), ErrorCode::NavigationRouteReadFailed);
            $this->assertScanFailures(ErrorCode::NavigationNodeReadFailed);
        });
        $this->failRead('HAVING dist_squared', function (): void {
            $this->assertFailure($this->ability('list-scan-targets', ['ship_id' => $this->ship]), ErrorCode::NavigationNodeReadFailed);
        });
        $edges = helm(EdgeRepository::class);
        $this->assertNull($edges->getBetween($this->origin, $this->target));
        $this->failQuery("INSERT INTO `{$wpdb->prefix}helm_nav_edges`", function () use ($edges): void {
            try {
                $edges->create($this->origin, $this->target, 1.0);
                $this->fail('Expected a failed edge insert.');
            } catch (QueryFailure $error) {
                $this->assertStringContainsString('helm_test_missing_column', $error->getMessage());
            }
        });
        $this->assertNull($edges->getBetween($this->origin, $this->target));
        $edge = $edges->create($this->origin, $this->target, 1.0);
        $this->assertSame($edge->id, $edges->save($edge)->id);
        $this->expectException(QueryFailure::class);
        $this->failRead('WHERE node_a_id =', fn () => $edges->getBetween($this->origin, $this->target));
    }

    public function test_failed_edge_write_rolls_back_the_waypoint_and_retries_the_scan_once(): void
    {
        Date::withTestNow(Date::now(), function (): void {
            global $wpdb;
            $target = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'FAR', 'distanceLy' => 20.0]));
            $scan = wp_get_ability('helm/scan-route')->execute(['ship_id' => $this->ship, 'target_node_id' => $target->id]);
            $actions = helm(ActionRepository::class);
            $states = helm(ShipStateRepository::class);
            $nodes = helm(NodeRepository::class);
            $edges = helm(UserEdgeRepository::class);
            $worker = helm(ActionProcessor::class);
            $before = $states->find($this->ship);
            $waypoints = $nodes->countWaypoints();
            $original = helm(RandomSource::class);
            $rolls = new SimulationRandomSource();
            $rolls->setRolls([0.0, 0.0]);
            helm()->getContainer()->singleton(RandomSource::class, $rolls);
            try {
                Date::setTestNow($actions->find($scan['id'])->deferred_until);
                $this->failQuery("INSERT INTO `{$wpdb->prefix}helm_nav_edges`", function () use ($worker): void {
                    $this->assertSame(1, $worker->processReady()->retried);
                });
                $this->assertEquals($before, $states->find($this->ship));
                $this->assertSame($waypoints, $nodes->countWaypoints());
                $this->assertSame(0, $edges->count(get_current_user_id()));
                Date::setTestNow($actions->find($scan['id'])->retry_at);
                $this->assertSame(1, $worker->processReady()->processed);
                $this->assertSame($waypoints + 1, $nodes->countWaypoints());
                $this->assertSame(1, $edges->count(get_current_user_id()));
            } finally {
                helm()->getContainer()->singleton(RandomSource::class, $original);
            }
        });
    }

    public function test_failed_history_page_preserves_the_cursor_for_retry(): void
    {
        $path = "/helm/v1/ships/{$this->ship}/actions";
        $input = ['ship_id' => $this->ship, 'per_page' => 1];
        $list = wp_get_ability('helm/list-actions');
        $this->assertSame([], $list->execute($input)['actions']);
        $history = helm(VisitHistory::class);
        $actions = helm(ActionRepository::class);
        foreach ([1, 2] as $index) {
            $order = new Action([
                'ship_post_id' => $this->ship,
                'type' => ActionType::ScanRoute,
                'params' => ['source_node_id' => $this->origin, 'target_node_id' => $this->target],
                'status' => ActionStatus::Failed,
                'result' => [],
            ]);
            $this->assertTrue($actions->insert($order));
            $ids[$index] = $order->id;
        }
        $cursor = $list->execute($input)['next_before'];
        $this->assertSame($ids[2], $cursor);
        $this->failRead("WHERE ship_post_id = {$this->ship}", function () use ($path, $input, $cursor, $history): void {
            foreach ([[], ['before' => $cursor]] as $params) {
                $request = new WP_REST_Request('GET', $path);
                $request->set_query_params($params);
                $this->assertFailure($request, ErrorCode::ActionReadFailed);
                $this->assertFailure($this->ability('list-actions', $input + $params), ErrorCode::ActionReadFailed);
            }
            try {
                $history->visit($this->ship, $cursor);
                $this->fail('History failure must interrupt visit reconstruction.');
            } catch (QueryFailure $error) {
                $this->assertStringContainsString('helm_test_missing_column', $error->getMessage());
            }
        });
        $this->assertSame($ids[1], $list->execute($input + ['before' => $cursor])['actions'][0]['id']);
    }

    public function test_node_collection_count_and_row_failures_return_safe_errors(): void
    {
        global $wpdb;
        $path = '/helm/v1/nodes';
        $code = ErrorCode::NavigationNodeReadFailed;
        $this->failRead("SELECT COUNT(*) FROM `{$wpdb->prefix}helm_nav_nodes` n", function () use ($path, $code): void {
            $this->assertFailure(new WP_REST_Request('GET', $path), $code);
            $this->assertFailure(new WP_REST_Request('HEAD', $path), $code);
        });
        $this->failRead('SELECT n.*, u.discovered_at', function () use ($path, $code): void {
            $this->assertFailure(new WP_REST_Request('GET', $path), $code);
            $included = new WP_REST_Request('GET', $path);
            $included->set_param('include', [$this->origin]);
            $this->assertFailure($included, $code);
            $this->assertFailure(new WP_REST_Request('GET', "{$path}/{$this->origin}"), $code);
            $this->assertFailure(new WP_REST_Request('GET', "{$path}/{$this->origin}/stars"), $code);
        });
    }

    public function test_node_read_failure_keeps_database_details_private(): void
    {
        $input = ['ship_id' => $this->ship];
        $this->failRead('SELECT n.*, u.discovered_at', function () use ($input): void {
            $this->assertFailure($this->ability('inspect-ship', $input), ErrorCode::NavigationNodeReadFailed);
            $this->assertFailure($this->ability('plan-route', $input + ['target_node_id' => $this->target]), ErrorCode::NavigationRouteReadFailed);
            $this->assertScanFailures(ErrorCode::NavigationNodeReadFailed);
        });
    }

    public function test_history_failure_never_replaces_retained_work_with_a_fresh_scan(): void
    {
        $actions = helm(ActionRepository::class);
        $action = new Action([
            'ship_post_id' => $this->ship,
            'type' => ActionType::ScanRoute,
            'params' => ['source_node_id' => $this->origin, 'target_node_id' => $this->target],
            'status' => ActionStatus::Failed,
            'runtime_state' => (new RuntimeState(work: 12.5))->toArray(),
            'result' => ['stop_reason' => StopReason::Resources->value],
        ]);
        $this->assertTrue($actions->insert($action));
        $states = helm(ShipStateRepository::class);
        $before = $states->find($this->ship);

        $this->failRead('JSON_EXTRACT(params', function (): void {
            $this->assertScanFailures(ErrorCode::NavigationScanHistoryReadFailed);
        });

        $this->assertEquals($before, $states->find($this->ship));
        $this->assertSame($action->id, $actions->findLatestScan($this->ship, $this->origin, $this->target)->id);
        $retry = wp_get_ability('helm/scan-route')->execute(['ship_id' => $this->ship, 'target_node_id' => $this->target]);
        $this->assertSame(12.5, $actions->find($retry['id'])->runtime_state['work']);
    }

    private function assertScanFailures(ErrorCode $code): void
    {
        $params = ['target_node_id' => $this->target];
        $input = ['ship_id' => $this->ship] + $params;
        $path = "/helm/v1/ships/{$this->ship}/actions";
        $preview = new WP_REST_Request('GET', $path . '/scan-preview');
        $preview->set_query_params($params);
        $submission = new WP_REST_Request('POST', $path);
        $submission->set_body_params(['type' => ActionType::ScanRoute->value, 'params' => $params]);

        $this->assertFailure($preview, $code);
        $this->assertFailure($this->ability('preview-route-scan', $input), $code);
        $this->assertFailure($submission, $code);
        $this->assertFailure($this->ability('scan-route', $input, 'POST'), $code);
    }

    /** @param array<string, int> $input */
    private function ability(string $name, array $input, string $method = 'GET'): WP_REST_Request
    {
        $request = new WP_REST_Request($method, "/wp-abilities/v1/abilities/helm/{$name}/run");
        if ($method === 'POST') {
            $request->set_header('Content-Type', 'application/json');
            $request->set_body(wp_json_encode(['input' => $input]));
        } else {
            $request->set_query_params(['input' => $input]);
        }
        return $request;
    }

    private function assertFailure(WP_REST_Request $request, ErrorCode $code): void
    {
        $response = rest_do_request($request);
        $this->assertSame($code->httpStatus(), $response->get_status(), $request->get_route() . ' ' . wp_json_encode($response->get_data()));
        $this->assertSame($code->code(), $response->get_data()['code']);
        $this->assertStringNotContainsString('helm_test_missing_column', wp_json_encode($response->get_data()));
    }

    private function failRead(string $fragment, callable $check): void
    {
        $this->failQuery($fragment, $check, 'SELECT');
    }

    private function failQuery(string $fragment, callable $check, string $prefix = ''): void
    {
        global $wpdb;
        $filter = static fn (string $sql): string => str_starts_with(ltrim($sql), $prefix) && str_contains($sql, $fragment)
            ? 'SELECT helm_test_missing_column'
            : $sql;
        $previous = $wpdb->suppress_errors();
        add_filter('query', $filter);
        try {
            $check();
        } finally {
            remove_filter('query', $filter);
            $wpdb->suppress_errors($previous);
        }
    }
}
