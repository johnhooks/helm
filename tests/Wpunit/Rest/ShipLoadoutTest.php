<?php

declare(strict_types=1);

namespace Tests\Wpunit\Rest;

use Helm\Broadcasting\Channel;
use Helm\Broadcasting\Contracts\EventRepository;
use Helm\Core\ErrorCode;
use Helm\Inventory\LocationType;
use Helm\Lib\Date;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\ShipFactory;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Products\Contracts\ProductRepository;
use lucatume\WPBrowser\TestCase\WPRestApiTestCase;
use RuntimeException;
use Tests\Support\WpunitTester;
use WP_REST_Request;
use WP_REST_Response;

/**
 * @covers \Helm\Rest\ShipController
 * @property WpunitTester $tester
 */
class ShipLoadoutTest extends WPRestApiTestCase
{
    private int $owner;
    private int $ship;

    public function set_up(): void
    {
        parent::set_up();
        $this->tester->haveOrigin();
        $this->owner = self::factory()->user->create(['role' => 'subscriber']);
        $this->ship = $this->tester->haveShip(['ownerId' => $this->owner, 'core_life' => 375])->postId();
        wp_set_current_user($this->owner);
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $query
     */
    private function request(array $body = [], array $query = []): WP_REST_Response
    {
        $request = new WP_REST_Request($body === [] ? 'GET' : 'POST', "/helm/v1/ships/{$this->ship}/loadout");
        $request->set_query_params($query);
        if ($body !== []) {
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode($body));
        }
        return rest_do_request($request);
    }

    private function spare(string $slug, ?int $owner = null): int
    {
        $product = helm(ProductRepository::class)->findBySlug($slug);
        $this->assertNotNull($product);
        return $this->tester->haveComponent([
            'user_id' => $owner ?? $this->owner,
            'product_id' => $product->id,
            'location_id' => $this->ship,
            'location_type' => LocationType::Ship,
            'slot' => null,
            'life' => $product->hp,
        ])->id;
    }

    public function test_snapshot_includes_only_owned_components_and_real_volume(): void
    {
        $other = self::factory()->user->create();
        $drive = $this->spare('dr_705');
        $this->spare('dr_305', $other);
        $result = $this->request();
        $this->assertSame(200, $result->get_status());
        $data = $result->get_data();
        $this->assertCount(5, $data['fitted']);
        $this->assertSame(300, $data['volume']);
        $this->assertEquals(45, $data['cargo_used']);
        $this->assertSame([$drive], array_column($data['spares'], 'id'));
        $this->assertArrayNotHasKey('meta', $data['spares'][0]);
        $core = array_column($data['fitted'], null, 'slot')['core'];
        $this->assertSame('epoch_s', $core['product']['slug']);
        $this->assertSame(375, $core['life']);
        $this->assertEquals(0.5, $core['condition']);
        wp_set_current_user($other);
        $this->assertSame(403, $this->request()->get_status());
        wp_set_current_user(0);
        $this->assertSame(401, $this->request()->get_status());
    }

    public function test_missing_system_is_not_reported_as_an_empty_hold(): void
    {
        $snapshot = $this->request()->get_data();
        $this->assertSame([], $snapshot['spares']);
        helm(InventoryRepository::class)->delete($snapshot['fitted'][0]['id']);
        $this->assertSame(409, $this->request()->get_status());
    }

    public function test_swap_persists_both_items_and_rejects_replayed_preview(): void
    {
        $drive = $this->spare('dr_705');
        $before = $this->request()->get_data();
        $old = array_column($before['fitted'], null, 'slot')['drive'];
        $command = ['slot' => 'drive', 'inventory_id' => $drive, 'revision' => $before['revision']];
        $result = $this->request($command);
        $this->assertSame(200, $result->get_status());
        $after = $result->get_data();
        $this->assertSame($drive, array_column($after['fitted'], 'id', 'slot')['drive']);
        $this->assertSame([$old['id']], array_column($after['spares'], 'id'));
        $this->assertEquals(30, $after['cargo_used']);
        $this->assertSame($after, $this->request()->get_data());
        $replay = $this->request($command);
        $this->assertSame(409, $replay->get_status());
        $this->assertSame(ErrorCode::LoadoutConflict->code(), $replay->get_data()['code']);
        $events = helm(EventRepository::class)->findAfterCursorForChannel(Channel::privateShip($this->ship), 0);
        $this->assertCount(1, $events);
        $this->assertTrue($events[0]->payload['loadout_changed']);
    }

    public function test_active_work_allows_preview_but_prevents_exchange(): void
    {
        $drive = $this->spare('dr_705');
        helm(ShipStateRepository::class)->updateCurrentAction($this->ship, 41);
        $view = $this->request()->get_data();
        $this->assertSame(41, $view['ship']['current_action_id']);
        $this->assertSame($drive, $view['spares'][0]['id']);
        $result = $this->request(['slot' => 'drive', 'inventory_id' => $drive, 'revision' => $view['revision']]);
        $this->assertSame(409, $result->get_status());
        $this->assertSame(ErrorCode::LoadoutBusy->code(), $result->get_data()['code']);
        $this->assertSame($view, $this->request()->get_data());
    }

    public function test_rejects_invalid_ownership_slot_source_and_stale_cargo(): void
    {
        $drive = $this->spare('dr_705');
        $other = self::factory()->user->create();
        $foreign = $this->spare('dr_305', $other);
        $view = $this->request()->get_data();
        $command = ['slot' => 'drive', 'inventory_id' => $drive, 'revision' => $view['revision']];
        $this->assertSame(409, $this->request(['slot' => 'core'] + $command)->get_status());
        $this->assertSame(409, $this->request(['inventory_id' => $foreign] + $command)->get_status());
        $this->assertSame(400, $this->request(['model_id' => 1] + $command)->get_status());
        $this->assertSame(400, $this->request(['id' => 0] + $command)->get_status());
        wp_set_current_user($other);
        $this->assertSame(403, $this->request($command)->get_status());
        wp_set_current_user($this->owner);
        $this->assertSame($view, $this->request()->get_data());
        $this->spare('dsc_mk1');
        $this->assertSame(409, $this->request($command)->get_status());
        $this->assertNull(helm(InventoryRepository::class)->find($drive)->slot);
    }

    public function test_changing_regeneration_rates_preserves_charge_and_item_life(): void
    {
        Date::setTestNow('2026-10-11 00:00:00');
        try {
            $states = helm(ShipStateRepository::class);
            $state = $states->find($this->ship);
            $state->power_full_at = Date::addSeconds(Date::now(), 3600);
            $state->shields_full_at = Date::addSeconds(Date::now(), 7200);
            $states->update($state);
            $core = $this->spare('epoch_r');
            $shield = $this->spare('aegis_eta');
            $before = $this->request()->get_data();
            $result = $this->request(['slot' => 'core', 'inventory_id' => $core, 'revision' => $before['revision']]);
            $this->assertSame(200, $result->get_status());
            $after = $result->get_data();
            $this->assertContains(375, array_column($after['spares'], 'life'));
            $response = $this->request(['slot' => 'shield', 'inventory_id' => $shield, 'revision' => $after['revision']]);
            $this->assertSame(200, $response->get_status());
            $ship = helm(ShipFactory::class)->build($this->ship);
            $this->assertEquals($state->power_max - 10, $ship->power()->getCurrentPower());
            $this->assertEquals(200, $ship->shields()->getMaxStrength());
            $this->assertEquals($state->shields_max - 20, $ship->shields()->getCurrentStrength());
        } finally {
            Date::setTestNow(null);
        }
    }

    public function test_legacy_url_cannot_offer_or_create_items_or_fit_personal_inventory(): void
    {
        $inventory = helm(InventoryRepository::class);
        $drive = $inventory->find($this->spare('dr_705'));
        $this->assertTrue($inventory->transfer($drive, $this->owner, LocationType::Personal, $this->ship));
        $before = $this->request()->get_data();
        $query = ['cheat' => 'outfit'];
        $this->assertSame([], $before['spares']);
        $this->assertArrayNotHasKey('offers', $before);
        $this->assertSame($before, $this->request([], $query)->get_data());
        $command = ['slot' => 'drive', 'revision' => $before['revision']];
        $this->assertSame(400, $this->request($command + ['model_id' => $drive->product_id], $query)->get_status());
        $this->assertSame(409, $this->request($command + ['inventory_id' => $drive->id], $query)->get_status());
        $this->assertSame($before, $this->request()->get_data());
        $this->assertSame(LocationType::Personal, $inventory->find($drive->id)->location_type);
    }

    public function test_spent_spare_cannot_be_fitted(): void
    {
        $inventory = helm(InventoryRepository::class);
        $item = $inventory->find($this->spare('epoch_r'));
        $item->life = 0;
        $inventory->update($item);
        $view = $this->request()->get_data();
        $result = $this->request(['slot' => 'core', 'inventory_id' => $item->id, 'revision' => $view['revision']]);
        $this->assertSame(409, $result->get_status());
        $this->assertSame($view, $this->request()->get_data());
    }

    public function test_over_capacity_fits_are_rejected(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $drive = $this->spare('dr_705');
        }
        $view = $this->request()->get_data();
        $result = $this->request(['slot' => 'drive', 'inventory_id' => $drive, 'revision' => $view['revision']]);
        $this->assertSame(409, $result->get_status());
        $this->assertSame($view, $this->request()->get_data());
    }

    public function test_unreadable_inventory_preserves_the_loadout_for_retry(): void
    {
        global $wpdb;
        $drive = $this->spare('dr_705');
        $before = $this->request()->get_data();
        $command = ['slot' => 'drive', 'inventory_id' => $drive, 'revision' => $before['revision']];
        $fail = static fn (string $sql): string => str_contains($sql, 'helm_inventory') && str_contains($sql, 'ORDER BY created_at DESC FOR UPDATE')
            ? 'SELECT helm_test_missing_column'
            : $sql;
        $previous = $wpdb->suppress_errors();
        add_filter('query', $fail);
        try {
            $result = $this->request($command);
            $this->assertSame(500, $result->get_status());
            $this->assertSame(ErrorCode::ShipReadFailed->code(), $result->get_data()['code']);
            $this->assertStringNotContainsString('helm_test_missing_column', wp_json_encode($result->get_data()));
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($previous);
        }
        $this->assertSame($before, $this->request()->get_data());
        $this->assertSame(200, $this->request($command)->get_status());
    }

    public function test_failed_state_write_is_a_loadout_failure_through_rest_and_the_ability(): void
    {
        global $wpdb;
        $shield = $this->spare('aegis_eta');
        $before = $this->request()->get_data();
        $command = ['slot' => 'shield', 'inventory_id' => $shield, 'revision' => $before['revision']];
        $ability = new WP_REST_Request('POST', '/wp-abilities/v1/abilities/helm/swap-component/run');
        $ability->set_header('Content-Type', 'application/json');
        $ability->set_body(wp_json_encode(['input' => ['ship_id' => $this->ship] + $command]));
        $fail = static fn (string $sql): string => str_starts_with($sql, 'UPDATE') && str_contains($sql, 'helm_ship_state')
            ? 'SELECT helm_test_missing_column'
            : $sql;

        $previous = $wpdb->suppress_errors();
        add_filter('query', $fail);
        try {
            foreach ([$this->request($command), rest_do_request($ability)] as $result) {
                $this->assertSame(409, $result->get_status());
                $this->assertSame(ErrorCode::LoadoutUnavailable->code(), $result->get_data()['code']);
                $this->assertSame('Unable to save the new loadout.', $result->get_data()['message']);
                $this->assertStringNotContainsString('helm_test_missing_column', wp_json_encode($result->get_data()));
            }
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($previous);
        }
        $this->assertSame($before, $this->request()->get_data());
    }

    public function test_failure_after_stowing_old_component_rolls_back_the_exchange(): void
    {
        $drive = $this->spare('dr_705');
        $before = $this->request()->get_data();
        $logs = $this->tester->fakeLogging();
        $failure = new RuntimeException('Injected failure');
        $writes = 0;
        $fail = static function (string $sql) use (&$writes, $failure): string {
            if (str_starts_with($sql, 'UPDATE') && str_contains($sql, 'helm_inventory') && ++$writes === 2) {
                throw $failure;
            }
            return $sql;
        };
        add_filter('query', $fail);
        try {
            $result = $this->request(['slot' => 'drive', 'inventory_id' => $drive, 'revision' => $before['revision']]);
            $this->assertSame(409, $result->get_status());
            $this->assertSame(ErrorCode::LoadoutUnavailable->code(), $result->get_data()['code']);
            $this->assertStringNotContainsString('Injected failure', $result->get_data()['message']);
        } finally {
            remove_filter('query', $fail);
        }
        $this->assertSame(2, $writes);
        $records = array_filter($logs->getRecords(), static fn ($record) => ($record->context['exception'] ?? null) === $failure);
        $this->assertCount(1, $records);
        $this->assertSame($this->ship, array_first($records)->context['ship_id']);
        $this->assertSame($before, $this->request()->get_data());
    }
}
