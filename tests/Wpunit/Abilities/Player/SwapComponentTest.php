<?php

declare(strict_types=1);

namespace Tests\Wpunit\Abilities\Player;

use Helm\Core\ErrorCode;
use Helm\Inventory\LocationType;
use Helm\Products\Contracts\ProductRepository;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;
use WP_REST_Request;

/**
 * @covers \Helm\Abilities\Player\SwapComponent
 * @property WpunitTester $tester
 */
class SwapComponentTest extends WPTestCase
{
    public function test_swap_requires_the_owned_item_and_current_revision(): void
    {
        $this->tester->haveOrigin();
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $ship = $this->tester->haveShip(['ownerId' => $owner])->postId();
        wp_set_current_user($owner);
        $drive = helm(ProductRepository::class)->findBySlug('dr_705');
        $item = $this->tester->haveComponent([
            'user_id' => $owner,
            'product_id' => $drive->id,
            'location_id' => $ship,
            'location_type' => LocationType::Ship,
            'slot' => null,
            'life' => $drive->hp,
        ]);
        $inspect = wp_get_ability('helm/inspect-loadout');
        $before = $inspect->execute(['ship_id' => $ship]);
        $old = array_column($before['fitted'], 'inventory_id', 'slot')['drive'];
        $choice = $before['spares'][0];
        $input = [
            'ship_id' => $ship,
            'inventory_id' => $item->id,
            'slot' => 'drive',
            'revision' => $before['revision'],
        ];
        $ability = wp_get_ability('helm/swap-component');
        $this->assertWPError($ability->execute(['slot' => 'core'] + $input));
        $this->assertWPError($ability->execute(['inventory_id' => $old] + $input));
        $this->assertSame($before, $inspect->execute(['ship_id' => $ship]));

        $request = new WP_REST_Request('POST', '/wp-abilities/v1/abilities/helm/swap-component/run');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(wp_json_encode(['input' => $input]));
        $response = rest_do_request($request);
        $this->assertSame(200, $response->get_status());
        $after = $response->get_data();
        $this->assertNotSame($before['revision'], $after['revision']);
        $this->assertSame([$old], array_column($after['spares'], 'inventory_id'));
        $this->assertSame($item->id, array_column($after['fitted'], 'inventory_id', 'slot')['drive']);
        foreach ($after['readings'] as $key => $value) {
            $this->assertEqualsWithDelta($value, $before['readings'][$key] + $choice['delta'][$key], 0.00001);
        }
        $error = $ability->execute($input);
        $this->assertWPError($error);
        $this->assertSame(ErrorCode::LoadoutConflict->code(), $error->get_error_code());
        $this->assertSame($after, $inspect->execute(['ship_id' => $ship]));
        wp_set_current_user(self::factory()->user->create());
        $this->assertSame(403, rest_do_request($request)->get_status());
    }
}
