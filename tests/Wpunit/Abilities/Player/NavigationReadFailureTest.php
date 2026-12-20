<?php

declare(strict_types=1);

namespace Tests\Wpunit\Abilities\Player;

use Helm\Core\ErrorCode;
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

    public function test_unavailable_drive_history_is_distinct_from_no_observations(): void
    {
        $path = "/helm/v1/ships/{$this->ship}/observations";
        $this->failRead('SELECT local_node, observed_at', function () use ($path): void {
            $this->assertFailure(new WP_REST_Request('GET', $path), ErrorCode::ShipObservationsReadFailed);
            $this->assertFailure($this->ability('list-observations', ['ship_id' => $this->ship]), ErrorCode::ShipObservationsReadFailed);
        });
        $this->assertSame([], rest_do_request($path)->get_data());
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
        $this->assertSame(500, $response->get_status(), $request->get_route() . ' ' . wp_json_encode($response->get_data()));
        $this->assertSame($code->code(), $response->get_data()['code']);
        $this->assertStringNotContainsString('helm_test_missing_column', wp_json_encode($response->get_data()));
    }

    private function failRead(string $fragment, callable $check): void
    {
        global $wpdb;
        $filter = static fn (string $sql): string => str_starts_with(ltrim($sql), 'SELECT') && str_contains($sql, $fragment)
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
