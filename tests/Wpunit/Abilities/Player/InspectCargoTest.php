<?php

declare(strict_types=1);

namespace Tests\Wpunit\Abilities\Player;

use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Inventory\Models\Item;
use Helm\ShipLink\ShipFactory;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;
use WP_REST_Request;

/**
 * @covers \Helm\Abilities\Player\InspectCargo
 * @property WpunitTester $tester
 */
class InspectCargoTest extends WPTestCase
{
    public function test_pages_exclude_installed_components_and_share_whole_hold_totals(): void
    {
        $this->tester->haveOrigin();
        $post = $this->tester->haveShip();
        $id = $post->postId();
        wp_set_current_user($post->ownerId());
        $ability = wp_get_ability('helm/inspect-cargo');
        $input = ['ship_id' => $id, 'per_page' => 1];
        $empty = $ability->execute($input);
        $this->assertSame([], $empty['items']);
        $this->assertEquals($empty['capacity'], $empty['free']);

        $ship = helm(ShipFactory::class)->build($id);
        $sensor = $ship->getLoadout()->sensor()->product();
        $itemId = helm(InventoryRepository::class)->insert(new Item([
            'user_id' => $post->ownerId(),
            'product_id' => $sensor->id,
            'location_type' => LocationType::Ship,
            'location_id' => $id,
            'life' => 20,
            'meta' => ['owner_history' => [23]],
        ]));
        $this->tester->haveProduct(['slug' => 'iron_ore', 'type' => 'resource', 'label' => 'Iron']);
        $quantity = ($empty['capacity'] - $sensor->footprint) * 10;
        $ship->cargo()->add('iron_ore', $quantity);
        $ore = $ability->execute($input);
        $spare = $ability->execute($input + ['page' => 2]);
        $this->assertSame(2, $ore['total']);
        $this->assertTrue($ore['has_more']);
        $this->assertFalse($spare['has_more']);
        $this->assertSame($quantity, $ore['items'][0]['quantity']);
        $this->assertNull($ore['items'][0]['condition']);
        $this->assertSame($itemId, $spare['items'][0]['inventory_id']);
        $this->assertSame(20, $spare['items'][0]['life']);
        $this->assertArrayNotHasKey('meta', $spare['items'][0]);
        $this->assertSame($ore['used'], $spare['used']);
        $this->assertEquals($empty['capacity'], $ore['used']);
        $this->assertEquals(0, $spare['free']);
        $this->assertSame([], $ability->execute($input + ['page' => 3])['items']);

        $request = new WP_REST_Request('GET', '/wp-abilities/v1/abilities/helm/inspect-cargo/run');
        $request->set_param('input', $input);
        $this->assertEquals($ore, rest_do_request($request)->get_data());
        wp_set_current_user(self::factory()->user->create());
        $this->assertSame(403, rest_do_request($request)->get_status());
    }
}
