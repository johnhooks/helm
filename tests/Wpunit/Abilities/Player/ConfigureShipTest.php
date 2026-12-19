<?php

declare(strict_types=1);

namespace Tests\Wpunit\Abilities\Player;

use Helm\Broadcasting\Channel;
use Helm\Broadcasting\Contracts\EventRepository;
use Helm\ShipLink\Contracts\ShipStateRepository;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;
use WP_REST_Request;
use WP_REST_Response;

/**
 * @covers \Helm\Abilities\Player\ConfigureShip
 * @covers \Helm\ShipLink\ShipConfiguration
 * @property WpunitTester $tester
 */
class ConfigureShipTest extends WPTestCase
{
    private int $ship;

    public function set_up(): void
    {
        parent::set_up();
        $this->tester->haveOrigin();
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $this->ship = $this->tester->haveShip(['ownerId' => $owner])->postId();
        wp_set_current_user($owner);
    }

    public function test_configures_once_and_returns_bridge_state(): void
    {
        $input = ['ship_id' => $this->ship, 'power_mode' => 'efficiency'];
        $response = $this->configure($input);
        $this->assertSame(200, $response->get_status());
        $this->assertSame('efficiency', $response->get_data()['power_mode']);
        $this->assertSame($response->get_data(), wp_get_ability('helm/configure-ship')->execute($input));
        $reading = wp_get_ability('helm/inspect-ship')->execute(['ship_id' => $this->ship]);
        $this->assertSame($response->get_data(), $reading['state']);
        $events = helm(EventRepository::class)->findAfterCursorForChannel(Channel::privateShip($this->ship), 0);
        $this->assertCount(1, $events);
        $this->assertSame('efficiency', $events[0]->payload['ship_state']['power_mode']);
    }

    public function test_invalid_changes_and_foreign_ships_leave_settings_untouched(): void
    {
        $states = helm(ShipStateRepository::class);
        $before = $states->find($this->ship);
        $input = ['ship_id' => $this->ship];
        foreach ([[], ['power_mode' => 'warp'], ['power_mode' => 'overdrive', 'power_max' => 1000]] as $settings) {
            $this->assertSame(400, $this->configure($input + $settings)->get_status());
        }
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $this->assertSame(403, $this->configure($input + ['power_mode' => 'overdrive'])->get_status());
        $this->assertEquals($before, $states->find($this->ship));
    }

    /** @param array<string, mixed> $input */
    private function configure(array $input): WP_REST_Response
    {
        $request = new WP_REST_Request('POST', '/wp-abilities/v1/abilities/helm/configure-ship/run');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(wp_json_encode(['input' => $input]));
        return rest_do_request($request);
    }
}
