<?php

declare(strict_types=1);

namespace Tests\Wpunit\Abilities\Player;

use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Inventory\Models\Item;
use Helm\ShipLink\Refit;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;
use WP_REST_Request;

/**
 * @covers \Helm\Abilities\Player\InspectLoadout
 * @covers \Helm\ShipLink\Resources\LoadoutResource
 * @property WpunitTester $tester
 */
class InspectLoadoutTest extends WPTestCase
{
    public function test_owned_spares_compare_individually_without_changing_the_loadout(): void
    {
        $this->tester->haveOrigin();
        $ship = $this->tester->haveShip(['current_action_id' => 17]);
        $id = $ship->postId();
        wp_set_current_user($ship->ownerId());
        $request = new WP_REST_Request('GET', '/wp-abilities/v1/abilities/helm/inspect-loadout/run');
        $request->set_param('input', ['ship_id' => $id]);
        $baseline = rest_do_request($request)->get_data();
        $this->assertSame([], $baseline['spares']);
        $this->assertSame(17, $baseline['current_action_id']);
        $sensor = $this->tester->haveProduct(['type' => 'sensor', 'range' => 10.0, 'chance' => 0.85]);
        $other = self::factory()->user->create();
        $expected = [];
        foreach ([80, 40, 0, 90] as $life) {
            $item = helm(InventoryRepository::class)->insert(new Item([
                'user_id' => $life === 90 ? $other : $ship->ownerId(),
                'product_id' => $sensor->id,
                'location_type' => LocationType::Ship,
                'location_id' => $id,
                'life' => $life,
            ]));
            if ($life === 80 || $life === 40) {
                $expected[] = $item;
            }
        }
        $before = helm(Refit::class)->read($id, $ship->ownerId())->toArray();
        $view = rest_do_request($request)->get_data();
        $this->assertSame($before['revision'], $view['revision']);
        $this->assertSame($expected, array_column($view['spares'], 'inventory_id'));
        $this->assertSame([0.8, 0.4], array_column($view['spares'], 'condition'));
        $this->assertSame($baseline['fitted'], $view['fitted']);
        $delta = $view['spares'][0]['delta'];
        $this->assertEquals(85, $view['readings']['accuracy_percent'] + $delta['accuracy_percent']);
        $this->assertEquals(0, $delta['jump_range_ly']);
        $this->assertSame($before, helm(Refit::class)->read($id, $ship->ownerId())->toArray());
        wp_set_current_user($other);
        $this->assertSame(403, rest_do_request($request)->get_status());
    }
}
