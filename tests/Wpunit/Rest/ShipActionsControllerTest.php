<?php

declare(strict_types=1);

namespace Tests\Wpunit\Rest;

use Helm\Broadcasting\Channel;
use Helm\Broadcasting\Contracts\EventRepository;
use Helm\Core\ErrorCode;
use Helm\Database\QueryFailure;
use Helm\Database\Schema;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Navigation\Contracts\EdgeRepository;
use Helm\Navigation\Contracts\NodeRepository;
use Helm\Navigation\Contracts\UserNodeRepository;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\Models\Action;
use Helm\Ships\ShipPost;
use Helm\StellarWP\Models\Model;
use lucatume\WPBrowser\TestCase\WPRestApiTestCase;
use Tests\Support\WpunitTester;
use Helm\Navigation\Contracts\UserEdgeRepository;
use Helm\ShipLink\ShipFactory;
use WP_REST_Request;
use Helm\ShipLink\Contracts\ShipStateRepository;

/**
 * @covers \Helm\Rest\ShipActionsController
 *
 * @property WpunitTester $tester
 */
class ShipActionsControllerTest extends WPRestApiTestCase
{
    private const ROUTE = '/helm/v1/ships/(?P<id>\\d+)/actions';

    private NodeRepository $nodeRepository;
    private EdgeRepository $edgeRepository;

    private int $ownerId;
    private int $otherId;

    /** @var int Node ID for the "from" star. */
    private int $fromNodeId;

    /** @var int Node ID for the "to" star. */
    private int $toNodeId;

    /** @var int Discovered edge ID for the direct route. */
    private int $edgeId;

    /**
     * Create test fixtures inside the WPLoader transaction.
     *
     * Data creation must happen in set_up() (not _before()) because
     * wp-browser calls _before() BEFORE start_transaction(). Any data
     * created in _before() would be auto-committed and leak across tests.
     */
    public function set_up(): void
    {
        parent::set_up();

        $this->tester->haveOrigin();

        $this->nodeRepository = helm(NodeRepository::class);
        $this->edgeRepository = helm(EdgeRepository::class);

        // Create two stars with a navigation edge.
        $star1 = $this->tester->haveStar(['id' => 'REST_FROM', 'distanceLy' => 0.0]);
        $star2 = $this->tester->haveStar(['id' => 'REST_TO', 'distanceLy' => 5.0]);

        $node1 = $this->tester->getNodeForStar($star1);
        $node2 = $this->tester->getNodeForStar($star2);

        $edge = $this->edgeRepository->create($node1->id, $node2->id, 5.0);

        $this->fromNodeId = $node1->id;
        $this->toNodeId   = $node2->id;
        $this->edgeId     = $edge->id;

        // Create users.
        $this->ownerId = self::factory()->user->create(['role' => 'subscriber']);
        $this->otherId = self::factory()->user->create(['role' => 'subscriber']);

        helm(UserEdgeRepository::class)->upsert($this->ownerId, $this->edgeId);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    public function test_hidden_and_missing_targets_match_across_previews_abilities_and_submissions(): void
    {
        wp_set_current_user($this->ownerId);
        $ship = $this->createShip();
        $shipId = $ship->postId();
        $w = $this->nodeRepository->create(2, 1, 0);
        $edge = $this->edgeRepository->create($this->fromNodeId, $w->id, 2.25);
        $routes = helm(UserEdgeRepository::class);
        $routes->upsert($this->otherId, $edge->id);
        $states = helm(ShipStateRepository::class);
        $before = $states->find($shipId)->toArray();
        $errors = [];
        foreach ([$w->id, 99999999] as $target) {
            $params = ['target_node_id' => $target];
            $preview = new WP_REST_Request('GET', "/helm/v1/ships/{$shipId}/actions/scan-preview");
            $preview->set_query_params($params);
            $submission = $this->tester->postAction($shipId, ['type' => 'scan_route', 'params' => $params]);
            $replies = [];
            foreach ([rest_do_request($preview), $submission] as $response) {
                $this->assertGreaterThanOrEqual(400, $response->get_status());
                $replies[] = $response->get_data();
            }
            foreach (['plan-route', 'scan-route', 'inspect-system', 'system-discoveries', 'jump'] as $ability) {
                $input = match ($ability) {
                    'inspect-system' => ['node_id' => $target],
                    'system-discoveries' => ['ship_id' => $shipId, 'node_id' => $target],
                    'jump' => ['ship_id' => $shipId, 'from_node_id' => $this->fromNodeId, 'route' => [$edge->id]] + $params,
                    default => ['ship_id' => $shipId] + $params,
                };
                $error = wp_get_ability("helm/{$ability}")->execute($input);
                $this->assertWPError($error);
                $replies[] = [$error->get_error_code(), $error->get_error_message()];
            }
            $errors[] = $replies;
        }
        $this->assertSame($errors[0], $errors[1]);
        $this->assertSame([], helm(ActionRepository::class)->findForShip($shipId));
        $this->assertEquals($before, $states->find($shipId)->toArray());

        $navigation = helm(ShipFactory::class)->build($shipId)->navigation();
        $this->assertFalse($navigation->hasRouteTo($w->id));
        helm(UserNodeRepository::class)->upsert($this->ownerId, $w->id);
        $input = ['ship_id' => $shipId, 'target_node_id' => $w->id];
        $plan = wp_get_ability('helm/plan-route')->execute($input);
        $this->assertFalse($plan['reachable']);
        $this->assertSame([], $plan['route']);
        $this->assertFalse($navigation->hasRouteTo($w->id));
        $this->assertWPError(wp_get_ability('helm/jump')->execute($input + ['from_node_id' => $this->fromNodeId, 'route' => [$edge->id]]));
        $routes->upsert($this->ownerId, $edge->id);
        $this->assertTrue($navigation->hasRouteTo($w->id));
        $this->assertFalse($navigation->hasRouteTo($this->fromNodeId));
        $this->assertSame([$edge->id], wp_get_ability('helm/plan-route')->execute($input)['route']);
    }

    public function test_scan_preview_uses_owned_ship_and_does_not_queue_or_mutate_it(): void
    {
        $ship = $this->createShip();
        wp_set_current_user($this->ownerId);
        $state = helm(ShipFactory::class)->build($ship->postId())->getState()->toArray();
        $request = new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/actions/scan-preview');
        $request->set_query_params(['source_node_id' => $this->fromNodeId, 'target_node_id' => $this->toNodeId]);
        $response = rest_do_request($request);
        $this->assertSame(200, $response->get_status());
        $data = $response->get_data();
        $this->assertSame(12.0, $data['initial_draw']);
        $this->assertGreaterThan(1, count($data['points']));
        $this->assertLessThanOrEqual(145, count($data['points']));
        $this->assertArrayNotHasKey('runtime_state', $data);
        $this->assertArrayNotHasKey('discoveries', $data);
        $this->assertEquals($state, helm(ShipFactory::class)->build($ship->postId())->getState()->toArray());
        $this->assertSame([], helm(ActionRepository::class)->findForShip($ship->postId()));
        wp_set_current_user($this->otherId);
        $this->assertSame(403, rest_do_request($request)->get_status());
        wp_set_current_user(0);
        $this->assertSame(401, rest_do_request($request)->get_status());
        wp_set_current_user($this->ownerId);
        $states = helm(ShipStateRepository::class);
        $states->delete($ship->postId());
        $this->assertGreaterThanOrEqual(400, rest_do_request($request)->get_status());
        $this->assertNull($states->find($ship->postId()));
    }

    public function test_scan_preview_rejects_an_origin_that_does_not_match_the_ship(): void
    {
        $ship = $this->createShip();
        wp_set_current_user($this->ownerId);
        $request = new WP_REST_Request('GET', '/helm/v1/ships/' . $ship->postId() . '/actions/scan-preview');
        $request->set_query_params(['source_node_id' => $this->toNodeId, 'target_node_id' => $this->toNodeId]);
        $response = rest_do_request($request);
        $this->assertGreaterThanOrEqual(400, $response->get_status());
        $this->assertSame([], helm(ActionRepository::class)->findForShip($ship->postId()));
    }

    /**
     * Create a ship owned by the test owner, positioned at the "from" node.
     *
     * @param array<string, mixed> $overrides
     */
    private function createShip(array $overrides = []): ShipPost
    {
        return $this->tester->haveShip(array_merge([
            'ownerId'   => $this->ownerId,
            'node_id'   => $this->fromNodeId,
            'core_life' => 1000.0,
        ], $overrides));
    }

    /**
     * @return array{from_node_id: int, target_node_id: int, route: int[]}
     */
    private function jumpParams(): array
    {
        return [
            'from_node_id' => $this->fromNodeId,
            'target_node_id' => $this->toNodeId,
            'route' => [$this->edgeId],
        ];
    }

    // ------------------------------------------------------------------
    // Tests
    // ------------------------------------------------------------------

    public function test_register_routes(): void
    {
        $routes = rest_get_server()->get_routes();

        $this->assertArrayHasKey('/helm/v1/ships/(?P<id>\\d+)/actions', $routes);
    }

    public function test_requires_authentication(): void
    {
        $ship = $this->createShip();

        wp_set_current_user(0);
        $response = $this->tester->postAction($ship->postId(), [
            'type' => 'jump',
        ]);

        $this->assertErrorResponse('rest_not_logged_in', $response, 401);
    }

    public function test_rejects_non_owner(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->otherId);
        $response = $this->tester->postAction($ship->postId(), [
            'type' => 'jump',
        ]);

        $this->assertErrorResponse('rest_forbidden', $response, 403);
    }

    public function test_returns_404_for_missing_ship(): void
    {
        wp_set_current_user($this->ownerId);
        $response = $this->tester->postAction(999999, [
            'type' => 'jump',
        ]);

        $this->assertErrorResponse('helm.ship.not_found', $response, 404);
    }

    public function test_returns_404_for_non_ship_post(): void
    {
        $pageId = self::factory()->post->create(['post_type' => 'page']);

        wp_set_current_user($this->ownerId);
        $response = $this->tester->postAction($pageId, [
            'type' => 'jump',
        ]);

        $this->assertErrorResponse('helm.ship.not_found', $response, 404);
    }

    public function test_rejects_invalid_action_type(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $response = $this->tester->postAction($ship->postId(), [
            'type' => 'bogus',
        ]);

        $this->assertErrorResponse('rest_invalid_param', $response, 400);
    }

    /** @return array<string, array{string, string, int, ErrorCode, bool}> */
    public static function failedJumpQueries(): array
    {
        return [
            'ship lock' => ['SELECT', 'FOR UPDATE NOWAIT', 1, ErrorCode::ShipReadFailed, false],
            'route lookup' => ['SELECT', 'ue.edge_id IN (', 1, ErrorCode::NavigationEdgeReadFailed, false],
            'action insert' => ['INSERT', Schema::TABLE_SHIP_ACTIONS, 1, ErrorCode::ActionInsertFailed, false],
            'ship update' => ['UPDATE', Schema::TABLE_SHIP_STATE, 1, ErrorCode::ActionInsertFailed, true],
            'second broadcast' => ['INSERT', Schema::TABLE_BROADCAST_EVENTS, 2, ErrorCode::ActionInsertFailed, true],
        ];
    }

    /** @dataProvider failedJumpQueries */
    public function test_failed_query_rejects_both_jump_submissions_without_side_effects(
        string $verb,
        string $fragment,
        int $occurrence,
        ErrorCode $code,
        bool $inserted,
    ): void {
        global $wpdb;
        $id = $this->createShip()->postId();
        wp_set_current_user($this->ownerId);
        $states = helm(ShipStateRepository::class);
        $state = $states->find($id);
        $inventory = helm(InventoryRepository::class);
        $items = $inventory->findAtLocation($this->ownerId, LocationType::Ship, $id);
        $events = helm(EventRepository::class);
        $channel = Channel::privateShip($id);
        $before = $events->findAfterCursorForChannel($channel, 0);
        $ability = new WP_REST_Request('POST', '/wp-abilities/v1/abilities/helm/jump/run');
        $ability->set_header('Content-Type', 'application/json');
        $ability->set_body(wp_json_encode(['input' => ['ship_id' => $id] + $this->jumpParams()]));
        $requests = [
            fn () => $this->tester->postAction($id, ['type' => 'jump', 'params' => $this->jumpParams()]),
            fn () => rest_do_request($ability),
        ];
        foreach ($requests as $submit) {
            $hits = 0;
            $fail = static function (string $sql) use ($verb, $fragment, $occurrence, &$hits): string {
                if (str_starts_with($sql, $verb) && str_contains($sql, $fragment) && ++$hits === $occurrence) {
                    return 'SELECT helm_test_missing_column';
                }
                return $sql;
            };
            $logs = $this->tester->fakeLogging();
            $previous = $wpdb->suppress_errors();
            add_filter('query', $fail);
            try {
                $response = $submit();
            } finally {
                remove_filter('query', $fail);
                $wpdb->suppress_errors($previous);
            }

            $this->assertSame($occurrence, $hits);
            $this->assertErrorResponse($code->code(), $response, 500);
            $this->assertStringNotContainsString('helm_test_missing_column', wp_json_encode($response->get_data()));
            $failures = array_filter($logs->getRecords(), static fn ($record) => ($record->context['event'] ?? '') === 'action.creation_failed');
            $this->assertCount(1, $failures);
            $context = array_first($failures)->context;
            $this->assertSame($id, $context['ship_id']);
            if ($inserted) {
                $this->assertGreaterThan(0, $context['action_id']);
            } else {
                $this->assertNull($context['action_id']);
            }
            $this->assertInstanceOf(QueryFailure::class, $context['exception']);
            $this->assertStringContainsString('helm_test_missing_column', $context['exception']->getMessage());
            $this->assertSame([], helm(ActionRepository::class)->findForShip($id));
            $this->assertEquals($state, $states->find($id));
            $this->assertEquals($items, $inventory->findAtLocation($this->ownerId, LocationType::Ship, $id));
            $this->assertEquals($before, $events->findAfterCursorForChannel($channel, 0));
        }
        $this->assertTrue($states->update($state));
    }

    public function test_creates_action_successfully(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $response = $this->tester->postAction($ship->postId(), [
            'type'   => 'jump',
            'params' => $this->jumpParams(),
        ]);

        $this->assertSame(201, $response->get_status());

        $data = $response->get_data();
        $this->assertSame($ship->postId(), $data['ship_post_id']);
        $this->assertSame('jump', $data['type']);
        $this->assertSame(ActionStatus::Pending->value, $data['status']);
    }

    public function test_response_contains_action_fields(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $response = $this->tester->postAction($ship->postId(), [
            'type'   => 'jump',
            'params' => $this->jumpParams(),
        ]);

        $data = $response->get_data();

        $expected = [
            'id',
            'ship_post_id',
            'type',
            'status',
            'params',
            'result',
            'deferred_until',
            'created_at',
            'updated_at',
        ];

        foreach ($expected as $key) {
            $this->assertArrayHasKey($key, $data, "Missing key: {$key}");
        }
    }

    public function test_returns_409_when_ship_busy(): void
    {
        $ship = $this->createShip(['current_action_id' => 999]);

        wp_set_current_user($this->ownerId);
        $response = $this->tester->postAction($ship->postId(), [
            'type'   => 'jump',
            'params' => $this->jumpParams(),
        ]);

        $this->assertErrorResponse('helm.action.in_progress', $response, 409);
    }

    public function test_returns_422_for_validation_error(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $response = $this->tester->postAction($ship->postId(), [
            'type'   => 'jump',
            'params' => [],
        ]);

        $this->assertErrorResponse('helm.navigation.missing_target', $response, 422);
    }

    public function test_params_default_to_empty(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);

        // Omit params entirely — should default to [] and hit validation,
        // not a fatal error about missing params.
        $response = $this->tester->postAction($ship->postId(), [
            'type' => 'jump',
        ]);

        // The jump validator requires target_node_id, so we expect a validation
        // error — not a crash. This proves params defaults to [].
        $this->assertErrorResponse('helm.navigation.missing_target', $response, 422);
    }

    // ------------------------------------------------------------------
    // GET endpoints
    // ------------------------------------------------------------------

    public function test_get_routes_registered(): void
    {
        $routes = rest_get_server()->get_routes();

        $this->assertArrayHasKey('/helm/v1/ships/(?P<id>\\d+)/actions/(?P<actionId>\\d+)', $routes);
        $this->assertArrayHasKey('/helm/v1/actions/(?P<actionId>\\d+)', $routes);
    }

    public function test_get_by_id_returns_action(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);

        $createResponse = $this->tester->postAction($ship->postId(), [
            'type'   => 'scan_route',
            'params' => ['target_node_id' => $this->toNodeId],
        ]);

        $actionId = $createResponse->get_data()['id'];

        $response = $this->tester->getAction((int) $actionId);

        $this->assertSame(200, $response->get_status());

        $data = $response->get_data();
        $this->assertSame($actionId, $data['id']);
        $this->assertSame($ship->postId(), $data['ship_post_id']);
    }

    // ------------------------------------------------------------------
    // GET /actions (index)
    // ------------------------------------------------------------------

    public function test_index_returns_empty_array_when_no_actions(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $response = $this->tester->getActions($ship->postId());

        $this->assertSame(200, $response->get_status());
        $this->assertSame([], $response->get_data());
    }

    public function test_index_returns_actions_newest_first(): void
    {
        $ship = $this->createShip();
        $repo = helm(ActionRepository::class);

        // Insert completed actions directly to avoid the "one active action" constraint.
        $action1 = Action::fromData([
            'ship_post_id' => $ship->postId(),
            'type'         => 'scan_route',
            'status'       => ActionStatus::Fulfilled->value,
            'params'       => '{}',
        ], Model::BUILD_MODE_IGNORE_MISSING);
        $repo->insert($action1);

        $action2 = Action::fromData([
            'ship_post_id' => $ship->postId(),
            'type'         => 'jump',
            'status'       => ActionStatus::Fulfilled->value,
            'params'       => '{}',
        ], Model::BUILD_MODE_IGNORE_MISSING);
        $repo->insert($action2);

        wp_set_current_user($this->ownerId);
        $response = $this->tester->getActions($ship->postId());

        $this->assertSame(200, $response->get_status());

        $data = $response->get_data();
        $this->assertCount(2, $data);

        // Newest first (higher ID).
        $this->assertGreaterThan($data[1]['id'], $data[0]['id']);
        $this->assertSame('jump', $data[0]['type']);
        $this->assertSame('scan_route', $data[1]['type']);
    }

    public function test_index_respects_per_page_and_sets_link_header(): void
    {
        $ship = $this->createShip();
        $repo = helm(ActionRepository::class);

        // Insert 3 completed actions.
        for ($i = 0; $i < 3; $i++) {
            $action = Action::fromData([
                'ship_post_id' => $ship->postId(),
                'type'         => 'scan_route',
                'status'       => ActionStatus::Fulfilled->value,
                'params'       => '{}',
            ], Model::BUILD_MODE_IGNORE_MISSING);
            $repo->insert($action);
        }

        wp_set_current_user($this->ownerId);
        $response = $this->tester->getActions($ship->postId(), ['per_page' => 2]);

        $this->assertSame(200, $response->get_status());

        $data = $response->get_data();
        $this->assertCount(2, $data);

        // Should have a Link header with rel="next".
        $headers = $response->get_headers();
        $this->assertArrayHasKey('Link', $headers);
        $this->assertStringContainsString('rel="next"', $headers['Link']);
        $this->assertStringContainsString('before=', $headers['Link']);
    }

    public function test_index_cursor_pagination_no_overlap(): void
    {
        $ship = $this->createShip();
        $repo = helm(ActionRepository::class);

        // Insert 5 completed actions.
        $insertedIds = [];
        for ($i = 0; $i < 5; $i++) {
            $action = Action::fromData([
                'ship_post_id' => $ship->postId(),
                'type'         => 'scan_route',
                'status'       => ActionStatus::Fulfilled->value,
                'params'       => '{}',
            ], Model::BUILD_MODE_IGNORE_MISSING);
            $repo->insert($action);
            $insertedIds[] = $action->id;
        }

        wp_set_current_user($this->ownerId);

        // First page: 3 actions.
        $response1 = $this->tester->getActions($ship->postId(), ['per_page' => 3]);
        $page1     = $response1->get_data();
        $this->assertCount(3, $page1);

        // Parse the "before" cursor from the Link header.
        $headers = $response1->get_headers();
        $this->assertArrayHasKey('Link', $headers);

        preg_match('/before=(\d+)/', $headers['Link'], $matches);
        $this->assertNotEmpty($matches);
        $cursor = (int) $matches[1];

        // Second page: remaining 2 actions.
        $response2 = $this->tester->getActions($ship->postId(), [
            'per_page' => 3,
            'before'   => $cursor,
        ]);
        $page2 = $response2->get_data();
        $this->assertCount(2, $page2);

        // No overlap between pages.
        $page1Ids = array_column($page1, 'id');
        $page2Ids = array_column($page2, 'id');
        $this->assertEmpty(array_intersect($page1Ids, $page2Ids));
    }

    public function test_index_last_page_has_no_link_header(): void
    {
        $ship = $this->createShip();
        $repo = helm(ActionRepository::class);

        // Insert 2 actions, request with per_page=5.
        for ($i = 0; $i < 2; $i++) {
            $action = Action::fromData([
                'ship_post_id' => $ship->postId(),
                'type'         => 'scan_route',
                'status'       => ActionStatus::Fulfilled->value,
                'params'       => '{}',
            ], Model::BUILD_MODE_IGNORE_MISSING);
            $repo->insert($action);
        }

        wp_set_current_user($this->ownerId);
        $response = $this->tester->getActions($ship->postId(), ['per_page' => 5]);

        $this->assertSame(200, $response->get_status());
        $this->assertCount(2, $response->get_data());

        $headers = $response->get_headers();
        $this->assertArrayNotHasKey('Link', $headers);
    }

    public function test_index_requires_authentication(): void
    {
        $ship = $this->createShip();

        wp_set_current_user(0);
        $response = $this->tester->getActions($ship->postId());

        $this->assertErrorResponse('rest_not_logged_in', $response, 401);
    }

    public function test_index_rejects_non_owner(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->otherId);
        $response = $this->tester->getActions($ship->postId());

        $this->assertErrorResponse('rest_forbidden', $response, 403);
    }

    // ------------------------------------------------------------------
    // GET /actions/{actionId} (by ID, no ship context)
    // ------------------------------------------------------------------

    public function test_route_identifiers_cannot_be_replaced_by_query_or_body_parameters(): void
    {
        $shipId = $this->createShip()->postId();
        wp_set_current_user($this->ownerId);
        foreach (['actions', 'systems', 'exploration'] as $route) {
            $request = new WP_REST_Request('GET', "/helm/v1/ships/{$shipId}/{$route}");
            $request->set_query_params(['id' => $shipId + 1]);
            $this->assertErrorResponse('rest_invalid_param', rest_do_request($request), 400);
        }

        $request = new WP_REST_Request('GET', "/helm/v1/ships/{$shipId}/actions/12");
        $request->set_query_params(['actionId' => 13]);
        $this->assertErrorResponse('rest_invalid_param', rest_do_request($request), 400);

        $request = new WP_REST_Request('POST', '/helm/v1/actions/12/cancel');
        $request->set_body_params(['actionId' => 13]);
        $this->assertErrorResponse('rest_invalid_param', rest_do_request($request), 400);

        wp_set_current_user(0);
        $this->assertErrorResponse('rest_not_logged_in', rest_do_request($request), 401);
    }

    public function test_get_action_by_id_returns_action(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);

        $createResponse = $this->tester->postAction($ship->postId(), [
            'type'   => 'scan_route',
            'params' => ['target_node_id' => $this->toNodeId],
        ]);

        $actionId = $createResponse->get_data()['id'];

        $response = $this->tester->getAction((int) $actionId);

        $this->assertSame(200, $response->get_status());

        $data = $response->get_data();
        $this->assertSame($actionId, $data['id']);
        $this->assertSame($ship->postId(), $data['ship_post_id']);
    }

    public function test_get_action_by_id_returns_404_for_missing(): void
    {
        wp_set_current_user($this->ownerId);

        $response = $this->tester->getAction(999999);

        $this->assertErrorResponse('helm.action.not_found', $response, 404);
    }

    public function test_get_action_by_id_requires_authentication(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $createResponse = $this->tester->postAction($ship->postId(), [
            'type'   => 'scan_route',
            'params' => ['target_node_id' => $this->toNodeId],
        ]);
        $actionId = $createResponse->get_data()['id'];

        wp_set_current_user(0);
        $response = $this->tester->getAction((int) $actionId);

        $this->assertErrorResponse('rest_not_logged_in', $response, 401);
    }

    public function test_get_action_by_id_rejects_non_owner(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $createResponse = $this->tester->postAction($ship->postId(), [
            'type'   => 'scan_route',
            'params' => ['target_node_id' => $this->toNodeId],
        ]);
        $actionId = $createResponse->get_data()['id'];

        wp_set_current_user($this->otherId);
        $response = $this->tester->getAction((int) $actionId);

        $this->assertErrorResponse('rest_forbidden', $response, 403);
    }
}
