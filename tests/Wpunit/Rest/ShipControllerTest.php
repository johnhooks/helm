<?php

declare(strict_types=1);

namespace Tests\Wpunit\Rest;

use Helm\Broadcasting\Channel;
use Helm\Core\ErrorCode;
use Helm\Database\Schema;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Inventory\Models\Item;
use Helm\Broadcasting\Contracts\EventRepository;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\Ships\ShipPost;
use Helm\ShipLink\ShipFactory;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\ActionType;
use Helm\Lib\Date;
use lucatume\WPBrowser\TestCase\WPRestApiTestCase;
use RuntimeException;
use Tests\Support\WpunitTester;
use WP_REST_Response;
use WP_REST_Request;

/**
 * @covers \Helm\Rest\ShipController
 *
 * @property WpunitTester $tester
 */
class ShipControllerTest extends WPRestApiTestCase
{
    private int $ownerId;
    private int $otherId;

    public function set_up(): void
    {
        parent::set_up();

        $this->tester->haveOrigin();

        $this->ownerId = self::factory()->user->create(['role' => 'subscriber']);
        $this->otherId = self::factory()->user->create(['role' => 'subscriber']);
    }

    private function createShip(array $overrides = []): ShipPost
    {
        return $this->tester->haveShip(array_merge([
            'ownerId' => $this->ownerId,
        ], $overrides));
    }

    private function getShip(int $shipId): WP_REST_Response
    {
        $request = new WP_REST_Request('GET', "/helm/v1/ships/{$shipId}");
        return rest_do_request($request);
    }

    private function getCargo(int $shipId): WP_REST_Response
    {
        $request = new WP_REST_Request('GET', "/helm/v1/ships/{$shipId}/cargo");
        return rest_do_request($request);
    }

    public function test_register_routes(): void
    {
        $routes = rest_get_server()->get_routes();

        $this->assertArrayHasKey('/helm/v1/ships/(?P<id>\\d+)', $routes);
        $this->assertArrayHasKey('/helm/v1/ships/(?P<id>\\d+)/cargo', $routes);
    }

    public function test_requires_authentication(): void
    {
        $ship = $this->createShip();

        wp_set_current_user(0);
        $response = $this->getShip($ship->postId());

        $this->assertErrorResponse('rest_not_logged_in', $response, 401);
    }

    public function test_rejects_non_owner(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->otherId);
        $response = $this->getShip($ship->postId());

        $this->assertErrorResponse('rest_forbidden', $response, 403);
    }

    public function test_returns_404_for_missing_ship(): void
    {
        wp_set_current_user($this->ownerId);
        $response = $this->getShip(999999);

        $this->assertErrorResponse('helm.ship.not_found', $response, 404);
    }

    public function test_returns_state_directly(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $response = $this->getShip($ship->postId());

        $this->assertSame(200, $response->get_status());

        $data = $response->get_data();

        $expectedKeys = [
            'id',
            'power_mode',
            'power_full_at',
            'power_max',
            'shields_full_at',
            'shields_max',
            'hull_integrity',
            'hull_max',
            'node_id',
            'current_action_id',
            'created_at',
            'updated_at',
        ];

        foreach ($expectedKeys as $key) {
            $this->assertArrayHasKey($key, $data, "Missing key: {$key}");
        }
    }

    public function test_hull_integrity_defaults_to_100(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $response = $this->getShip($ship->postId());

        $data = $response->get_data();
        $this->assertSame(100.0, $data['hull_integrity']);
    }

    public function test_cargo_endpoint_returns_empty_array(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $response = $this->getCargo($ship->postId());

        $this->assertSame(200, $response->get_status());
        $this->assertSame([], $response->get_data());
    }

    public function test_cargo_endpoint_returns_resources(): void
    {
        $this->tester->haveProduct(['slug' => 'ore', 'type' => 'resource', 'label' => 'Ore']);
        $this->tester->haveProduct(['slug' => 'fuel', 'type' => 'resource', 'label' => 'Fuel']);
        $ship = $this->createShip();

        // Add cargo via the Ship object
        $shipFactory = helm(ShipFactory::class);
        $shipObj = $shipFactory->build($ship->postId());
        $shipObj->cargo()->add('ore', 100);
        $shipObj->cargo()->add('fuel', 50);

        wp_set_current_user($this->ownerId);
        $response = $this->getCargo($ship->postId());

        $this->assertSame(200, $response->get_status());
        $data = $response->get_data();
        $this->assertSame(100, $data['ore']);
        $this->assertSame(50, $data['fuel']);
    }

    public function test_cargo_reads_require_a_ship_position(): void
    {
        $id = $this->createShip(['node_id' => null])->postId();
        wp_set_current_user($this->ownerId);

        $this->assertErrorResponse('helm.ship.no_position', $this->getCargo($id), 422);
        $this->assertErrorResponse('helm.ship.no_position', rest_do_request("/helm/v1/ships/{$id}/cargo-items"), 422);

        $result = wp_get_ability('helm/inspect-cargo')->execute(['ship_id' => $id]);
        $this->assertWPError($result);
        $this->assertSame('helm.ship.no_position', $result->get_error_code());
        $this->assertSame(422, $result->get_error_data()['status']);
    }

    public function test_cargo_items_include_loose_equipment_and_resources(): void
    {
        $ore = $this->tester->haveProduct(['slug' => 'ore', 'type' => 'resource', 'label' => 'Ore']);
        $sensor = $this->tester->haveProduct(['slug' => 'spare_sensor', 'type' => 'sensor', 'label' => 'Spare sensor', 'hp' => 100]);
        $post = $this->createShip();
        $ship = helm(ShipFactory::class)->build($post->postId());
        $ship->cargo()->add('ore', 10);
        helm(InventoryRepository::class)->insert(new Item([
            'user_id' => $this->ownerId, 'product_id' => $sensor->id,
            'location_type' => LocationType::Ship, 'location_id' => $post->postId(),
            'slot' => null, 'life' => 40,
        ]));
        wp_set_current_user($this->ownerId);
        wp_cache_delete($ore->id, 'helm_products');
        wp_cache_delete($sensor->id, 'helm_products');
        $queries = [];
        $table = Schema::table(Schema::TABLE_PRODUCTS);
        $record = static function (string $sql) use ($table, &$queries): string {
            if (str_contains($sql, "SELECT * FROM {$table} WHERE id")) {
                $queries[] = $sql;
            }
            return $sql;
        };
        add_filter('query', $record);
        try {
            $response = rest_do_request(new WP_REST_Request('GET', '/helm/v1/ships/' . $post->postId() . '/cargo-items'));
        } finally {
            remove_filter('query', $record);
        }
        $this->assertCount(1, $queries);
        $this->assertSame(200, $response->get_status());
        $this->assertCount(2, $response->get_data());
        $byName = array_column($response->get_data(), null, 'label');
        $this->assertSame(10, $byName['Ore']['quantity']);
        $this->assertSame(40, $byName['Spare sensor']['life']);
        $this->assertSame('private, no-store', $response->get_headers()['Cache-Control']);
    }

    public function test_cargo_items_require_the_ship_owner(): void
    {
        $post = $this->createShip();
        $path = '/helm/v1/ships/' . $post->postId() . '/cargo-items';
        wp_set_current_user(0);
        $this->assertSame(401, rest_do_request(new WP_REST_Request('GET', $path))->get_status());
        wp_set_current_user($this->otherId);
        $this->assertSame(403, rest_do_request(new WP_REST_Request('GET', $path))->get_status());
    }

    public function test_response_has_self_link(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $response = $this->getShip($ship->postId());

        $links = $response->get_links();

        $this->assertArrayHasKey('self', $links);
        $this->assertStringEndsWith('/helm/v1/ships/' . $ship->postId(), $links['self'][0]['href']);
    }

    public function test_response_has_embeddable_systems_link(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $response = $this->getShip($ship->postId());

        $links = $response->get_links();

        $this->assertArrayHasKey('helm:systems', $links);
        $this->assertStringEndsWith('/helm/v1/ships/' . $ship->postId() . '/systems', $links['helm:systems'][0]['href']);
        $this->assertTrue($links['helm:systems'][0]['attributes']['embeddable'] ?? false);
    }

    public function test_embedded_systems_wrap_the_linked_collection(): void
    {
        $ship = $this->createShip();
        wp_set_current_user($this->ownerId);

        $data = rest_get_server()->response_to_data($this->getShip($ship->postId()), ['helm:systems']);

        $this->assertCount(1, $data['_embedded']['helm:systems']);
        $systems = $data['_embedded']['helm:systems'][0];
        $this->assertCount(5, $systems);
        $this->assertContains('core', array_column($systems, 'slot'));
        $this->assertContains('sensor', array_column($systems, 'slot'));
    }

    public function test_cargo_endpoint_requires_authentication(): void
    {
        $ship = $this->createShip();

        wp_set_current_user(0);
        $response = $this->getCargo($ship->postId());

        $this->assertErrorResponse('rest_not_logged_in', $response, 401);
    }

    public function test_cargo_endpoint_rejects_non_owner(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->otherId);
        $response = $this->getCargo($ship->postId());

        $this->assertErrorResponse('rest_forbidden', $response, 403);
    }

    // ---- PATCH /ships/{id} ----

    private function patchShip(int $shipId, array $body): WP_REST_Response
    {
        $request = new WP_REST_Request('PATCH', "/helm/v1/ships/{$shipId}");
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(wp_json_encode($body));

        return rest_do_request($request);
    }

    public function test_patch_updates_power_mode(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $response = $this->patchShip($ship->postId(), ['power_mode' => 'overdrive']);

        $this->assertSame(200, $response->get_status());

        $data = $response->get_data();
        $this->assertSame('overdrive', $data['power_mode']);

        // Verify it persisted
        $state = helm(ShipStateRepository::class)->find($ship->postId());
        $this->assertSame('overdrive', $state->power_mode->slug());
    }

    public function test_patch_preserves_get_links_and_embedded_systems(): void
    {
        $ship = $this->createShip();
        wp_set_current_user($this->ownerId);
        $server = rest_get_server();

        $response = $this->patchShip($ship->postId(), ['power_mode' => 'overdrive']);
        $patched = $server->response_to_data($response, ['helm:systems']);
        $current = $server->response_to_data($this->getShip($ship->postId()), ['helm:systems']);

        $this->assertSame(200, $response->get_status());
        $this->assertSame($current['_links'], $patched['_links']);
        $this->assertSame($current['_embedded']['helm:systems'], $patched['_embedded']['helm:systems']);
    }

    public function test_failed_power_update_hides_internal_error_and_keeps_previous_mode(): void
    {
        $ship = $this->createShip();
        wp_set_current_user($this->ownerId);
        $fail = static function (string $sql): string {
            if (str_starts_with($sql, 'UPDATE') && str_contains($sql, Schema::TABLE_SHIP_STATE)) {
                throw new RuntimeException('Injected failure');
            }
            return $sql;
        };
        add_filter('query', $fail);
        try {
            $response = $this->patchShip($ship->postId(), ['power_mode' => 'overdrive']);
        } finally {
            remove_filter('query', $fail);
        }

        $this->assertSame(500, $response->get_status());
        $this->assertSame(ErrorCode::ShipUpdateFailed->code(), $response->get_data()['code']);
        $this->assertStringNotContainsString('Injected failure', $response->get_data()['message']);
        $this->assertSame('normal', helm(ShipStateRepository::class)->find($ship->postId())->power_mode->slug());
    }

    public function test_power_mode_change_preserves_stored_charge(): void
    {
        Date::setTestNow('2026-10-11 00:00:00');
        try {
            $post = $this->createShip();
            $ship = helm(ShipFactory::class)->build($post->postId());
            $ship->getState()->power_full_at = $ship->power()->calculatePowerFullAtAfterConsumption(60);
            helm(ShipStateRepository::class)->update($ship->getState());
            wp_set_current_user($this->ownerId);
            foreach (['overdrive', 'efficiency', 'normal'] as $mode) {
                $this->assertSame(200, $this->patchShip($post->postId(), ['power_mode' => $mode])->get_status());
                $updated = helm(ShipFactory::class)->build($post->postId());
                $this->assertEqualsWithDelta(40, $updated->power()->getCurrentPower(), 0.01);
            }
        } finally {
            Date::setTestNow(null);
        }
    }

    public function test_due_cycle_must_be_processed_before_power_mode_changes(): void
    {
        Date::setTestNow('2026-10-11 00:00:00');
        try {
            $post = $this->createShip();
            $action = new Action([
                'ship_post_id' => $post->postId(),
                'type' => ActionType::ScanRoute,
                'params' => [],
                'deferred_until' => Date::now(),
            ]);
            $this->assertTrue(helm(ActionRepository::class)->insert($action));
            $state = helm(ShipStateRepository::class)->find($post->postId());
            $state->current_action_id = $action->id;
            helm(ShipStateRepository::class)->update($state);
            wp_set_current_user($this->ownerId);
            $this->assertSame(409, $this->patchShip($post->postId(), ['power_mode' => 'overdrive'])->get_status());
            $this->assertSame('normal', helm(ShipStateRepository::class)->find($post->postId())->power_mode->slug());
        } finally {
            Date::setTestNow(null);
        }
    }

    public function test_patch_broadcasts_ship_state_update(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $response = $this->patchShip($ship->postId(), ['power_mode' => 'overdrive']);

        $this->assertSame(200, $response->get_status());

        $events = helm(EventRepository::class)->findAfterCursorForChannel(
            Channel::privateShip($ship->postId()),
            0
        );

        $this->assertCount(1, $events);
        $this->assertSame('ship.state.updated', $events[0]->type->value);
        $this->assertSame($ship->postId(), $events[0]->payload['ship_state']['id']);
        $this->assertSame('overdrive', $events[0]->payload['ship_state']['power_mode']);
    }

    public function test_patch_rejects_invalid_power_mode(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $response = $this->patchShip($ship->postId(), ['power_mode' => 'warp']);

        $this->assertErrorResponse('rest_invalid_param', $response, 400);
    }

    public function test_patch_rejects_unknown_property(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $response = $this->patchShip($ship->postId(), ['warp_factor' => 9]);

        $this->assertErrorResponse('rest_invalid_param', $response, 400);
    }

    public function test_patch_rejects_empty_body(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $response = $this->patchShip($ship->postId(), []);

        $this->assertErrorResponse('rest_missing_callback_param', $response, 400);
    }

    public function test_patch_requires_authentication(): void
    {
        $ship = $this->createShip();

        wp_set_current_user(0);
        $response = $this->patchShip($ship->postId(), ['power_mode' => 'normal']);

        $this->assertErrorResponse('rest_not_logged_in', $response, 401);
    }

    public function test_patch_rejects_non_owner(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->otherId);
        $response = $this->patchShip($ship->postId(), ['power_mode' => 'normal']);

        $this->assertErrorResponse('rest_forbidden', $response, 403);
    }

    public function test_get_returns_default_power_mode(): void
    {
        $ship = $this->createShip();

        wp_set_current_user($this->ownerId);
        $response = $this->getShip($ship->postId());

        $data = $response->get_data();
        $this->assertSame('normal', $data['power_mode']);
    }
}
