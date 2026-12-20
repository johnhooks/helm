<?php

declare(strict_types=1);

namespace Tests\Wpunit\Rest;

use Helm\Broadcasting\Channel;
use Helm\Broadcasting\Contracts\EventRepository;
use Helm\Broadcasting\Event;
use Helm\Broadcasting\EventStream;
use Helm\Broadcasting\EventType;
use Helm\Broadcasting\ReverbSettings;
use Helm\Broadcasting\ReverbTransport;
use Helm\Rest\BroadcastController;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;
use WP_REST_Request;

/** @property WpunitTester $tester */
class BroadcastControllerTest extends WPTestCase
{
    public function test_authorizes_only_the_owner_using_a_server_side_signature(): void
    {
        $this->tester->haveOrigin();
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $ship = $this->tester->haveShip(['ownerId' => $owner]);
        $channel = Channel::privateShip($ship->postId());
        $settings = new ReverbSettings(appId: 'app', key: 'key', secret: 'secret', host: 'relay.test');
        $controller = new BroadcastController(helm(EventStream::class), new ReverbTransport($settings));
        $request = new WP_REST_Request('POST');
        $request->set_param('channel_name', $channel);
        $request->set_param('socket_id', '123.456');
        wp_set_current_user($owner);
        $this->assertSame(
            ['auth' => 'key:' . hash_hmac('sha256', '123.456:' . $channel, 'secret')],
            $controller->authorize($request)->get_data()
        );
        $this->assertArrayNotHasKey('secret', $settings->browser());
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $this->assertSame('helm.broadcast.channel_forbidden', $controller->authorize($request)->get_error_code());
        $request->set_param('channel_name', 'private-unknown.1');
        $this->assertSame('helm.broadcast.channel_forbidden', $controller->authorize($request)->get_error_code());
        wp_set_current_user(0);
        $this->assertSame('rest_not_logged_in', $controller->permissions()->get_error_code());
    }

    public function test_replay_endpoint_shares_heartbeat_authorization_and_cursor_contract(): void
    {
        $this->tester->haveOrigin();
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $ship = $this->tester->haveShip(['ownerId' => $owner]);
        $channel = Channel::privateShip($ship->postId());
        $event = helm(EventRepository::class)->append(new Event([
            'channel' => $channel, 'type' => EventType::ShipStateUpdated,
            'payload' => ['ship_state' => ['id' => $ship->postId()]],
        ]));
        wp_set_current_user($owner);
        $request = new WP_REST_Request('POST', '/helm/v1/broadcast/events');
        $request->set_param('channels', [$channel => 0, 'private-unknown.1' => 0]);
        $response = rest_do_request($request);
        $this->assertSame(200, $response->get_status());
        $data = $response->get_data()['channels'];
        $this->assertSame([$event->toPayload()], $data[$channel]['events']);
        $this->assertSame($event->id, $data[$channel]['cursor']);
        $this->assertFalse($data[$channel]['has_more']);
        $this->assertSame(403, $data['private-unknown.1']['error']['data']['status']);
    }

    public function test_replay_and_initial_cursor_failures_are_isolated_and_recoverable(): void
    {
        global $wpdb;
        $this->tester->haveOrigin();
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $ship = $this->tester->haveShip(['ownerId' => $owner])->postId();
        $channel = Channel::privateShip($ship);
        wp_set_current_user($owner);
        $stream = helm(EventStream::class);
        $this->assertSame(0, $stream->read([$channel => null])['channels'][$channel]['cursor']);
        $repo = helm(EventRepository::class);
        $first = $repo->append(new Event([
            'channel' => $channel, 'type' => EventType::ShipStateUpdated, 'payload' => ['ship_state' => ['id' => $ship]],
        ]));
        $next = $repo->append(new Event([
            'channel' => $channel, 'type' => EventType::ShipStateUpdated, 'payload' => ['ship_state' => ['id' => $ship]],
        ]));
        $fail = static fn (string $sql): string => str_contains($sql, 'WHERE channel =') ? 'SELECT missing_cursor_column' : $sql;
        $old = $wpdb->suppress_errors();
        add_filter('query', $fail);
        try {
            foreach ([null, $first->id] as $cursor) {
                $result = $stream->read([$channel => $cursor, 'private-unknown.1' => null])['channels'];
                $this->assertSame(403, $result['private-unknown.1']['error']['data']['status']);
                $this->assertSame(503, $result[$channel]['error']['data']['status']);
                $this->assertArrayNotHasKey('cursor', $result[$channel]);
                $this->assertStringNotContainsString('missing_cursor_column', wp_json_encode($result));
            }
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($old);
        }
        $this->assertSame($next->id, $stream->read([$channel => null])['channels'][$channel]['cursor']);
        $page = $stream->read([$channel => $first->id])['channels'][$channel];
        $this->assertSame([$next->toPayload()], $page['events']);
        $this->assertSame($next->id, $page['cursor']);
    }

    public function test_owned_channel_returns_service_unavailable_without_relay_configuration(): void
    {
        $this->tester->haveOrigin();
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $ship = $this->tester->haveShip(['ownerId' => $owner]);
        wp_set_current_user($owner);
        $controller = new BroadcastController(helm(EventStream::class), new ReverbTransport(new ReverbSettings()));
        $request = new WP_REST_Request('POST');
        $request->set_param('channel_name', Channel::privateShip($ship->postId()));
        $request->set_param('socket_id', '123.456');
        $error = $controller->authorize($request);
        $this->assertSame('helm.broadcast.unavailable', $error->get_error_code());
        $this->assertSame(503, $error->get_error_data()['status']);
    }

    public function test_unconfigured_transport_is_optional_and_auth_request_is_validated(): void
    {
        $this->assertNull((new ReverbSettings())->browser());
        wp_set_current_user(0);
        $request = new WP_REST_Request('POST', '/helm/v1/broadcast/auth');
        $request->set_param('socket_id', '123.456');
        $request->set_param('channel_name', 'private-ship.1');
        $this->assertSame(401, rest_do_request($request)->get_status());
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $request->set_param('socket_id', 'not-a-socket');
        $request->set_param('channel_name', 'private-ship.1');
        $this->assertSame(400, rest_do_request($request)->get_status());
    }
}
