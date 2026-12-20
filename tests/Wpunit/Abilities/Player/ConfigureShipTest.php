<?php

declare(strict_types=1);

namespace Tests\Wpunit\Abilities\Player;

use Helm\Broadcasting\Channel;
use Helm\Broadcasting\Contracts\EventRepository;
use Helm\Core\ErrorCode;
use Helm\Lib\Date;
use Helm\ShipLink\ActionResolver;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\ShipFactory;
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

    public function test_unreadable_checkpoint_cannot_change_historical_charge(): void
    {
        Date::withTestNow('2026-10-11 00:00:00', function (): void {
            global $wpdb;
            $states = helm(ShipStateRepository::class);
            $from = $this->tester->haveStar(['id' => 'ORIGIN', 'distanceLy' => 0.0]);
            $to = $this->tester->haveStar(['id' => 'TARGET', 'distanceLy' => 3.6]);
            $ship = helm(ShipFactory::class)->existing($this->ship);
            $state = $ship->getState();
            $state->node_id = $this->tester->getNodeForStar($from)->id;
            $state->power_full_at = $ship->power()->calculatePowerFullAtForLevel(0.25);
            $states->update($state);
            $scan = wp_get_ability('helm/scan-route')->execute([
                'ship_id' => $this->ship,
                'target_node_id' => $this->tester->getNodeForStar($to)->id,
            ]);
            $id = $scan['id'];
            Date::setTestNow('2026-10-11 00:09:00');
            wp_cache_delete($id, 'helm_ship_actions');
            $query = "SELECT * FROM {$wpdb->prefix}helm_ship_actions WHERE id = {$id}";
            $fail = static fn (string $sql): string => $sql === $query ? 'SELECT missing_action_column' : $sql;
            $previous = $wpdb->suppress_errors();
            add_filter('query', $fail);
            try {
                $this->assertModeChangeFails();
                $permission = wp_get_ability('helm/get-action')->check_permissions(['action_id' => $id]);
                $this->assertWPError($permission);
                $this->assertSame(ErrorCode::ActionReadFailed->code(), $permission->get_error_code());
                foreach (["/helm/v1/actions/{$id}", "/helm/v1/ships/{$this->ship}/actions/{$id}"] as $path) {
                    $response = rest_do_request($path);
                    $this->assertSame(500, $response->get_status());
                    $this->assertSame(ErrorCode::ActionReadFailed->code(), $response->get_data()['code']);
                    $this->assertStringNotContainsString('missing_action_column', wp_json_encode($response->get_data()));
                }
            } finally {
                remove_filter('query', $fail);
                $wpdb->suppress_errors($previous);
            }

            $input = ['ship_id' => $this->ship, 'power_mode' => 'overdrive'];
            $this->assertSame(409, $this->configure($input)->get_status());
            // The original cycle needs 1 MJ and had 1.083 MJ available at minute five.
            $resolved = helm(ActionResolver::class)->resolve($id);
            $this->assertSame(1, $resolved->runtime_state['completed']);
            $this->assertSame(200, $this->configure($input)->get_status());
        });
    }

    public function test_missing_referenced_action_blocks_changes_but_not_a_noop(): void
    {
        helm(ShipStateRepository::class)->updateCurrentAction($this->ship, 99999999);
        $this->assertModeChangeFails();
        $this->assertSame(200, $this->configure(['ship_id' => $this->ship, 'power_mode' => 'normal'])->get_status());
    }

    private function assertModeChangeFails(): void
    {
        $states = helm(ShipStateRepository::class);
        $before = $states->find($this->ship);
        $events = helm(EventRepository::class);
        $channel = Channel::privateShip($this->ship);
        $recorded = $events->findAfterCursorForChannel($channel, 0);
        $patch = new WP_REST_Request('PATCH', "/helm/v1/ships/{$this->ship}");
        $patch->set_header('Content-Type', 'application/json');
        $patch->set_body(wp_json_encode(['power_mode' => 'overdrive']));
        $input = ['ship_id' => $this->ship, 'power_mode' => 'overdrive'];
        foreach ([rest_do_request($patch), $this->configure($input)] as $response) {
            $this->assertSame(500, $response->get_status());
            $this->assertSame(ErrorCode::ShipUpdateFailed->code(), $response->get_data()['code']);
            $this->assertStringNotContainsString('missing_action_column', wp_json_encode($response->get_data()));
        }
        $this->assertEquals($before, $states->find($this->ship));
        $this->assertEquals($recorded, $events->findAfterCursorForChannel($channel, 0));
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
