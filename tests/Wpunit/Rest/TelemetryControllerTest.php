<?php

declare(strict_types=1);

namespace Tests\Wpunit\Rest;

use lucatume\WPBrowser\TestCase\WPTestCase;
use Tests\Support\WpunitTester;
use WP_REST_Request;
use WP_REST_Response;

/** @property WpunitTester $tester */
class TelemetryControllerTest extends WPTestCase
{
    /** @param array<string, mixed> $data */
    private function report(array $data): WP_REST_Response
    {
        $request = new WP_REST_Request('POST', '/helm/v1/telemetry/errors');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode($data, JSON_THROW_ON_ERROR));
        return rest_do_request($request);
    }

    public function test_logs_unmodified_diagnostics_with_server_identity(): void
    {
        $user = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user);
        $logs = $this->tester->fakeLogging();
        $response = $this->report([
            'event' => 'client.render_failed', 'user_id' => 999999,
            'location' => '/wp-admin/admin.php?nonce=hidden', 'build' => 'test-build',
            'details' => [
                'error' => [
                    'message' => 'Technical renderer fault',
                    'stack' => 'A private stack',
                    'cause' => ['code' => 'helm.ship.invalid_state'],
                ],
                'component_stack' => 'at ShipPanel',
                'password' => 'do not log', 'headers' => ['Authorization' => 'secret'],
                'nested' => ['api_key' => 'hidden', 'url' => 'https://site.test/api?token=secret'],
            ],
        ]);
        $this->assertSame(202, $response->get_status());
        $this->assertSame(['accepted' => true], $response->get_data());
        $this->assertCount(1, $logs->getRecords());
        $context = $logs->getRecords()[0]->context;
        $this->assertSame('client.error', $context['event']);
        $this->assertSame($user, $context['user_id']);
        $this->assertSame('test-build', $context['client_build']);
        $this->assertSame('A private stack', $context['details']['error']['stack']);
        $this->assertSame('at ShipPanel', $context['details']['component_stack']);
        $this->assertSame('do not log', $context['details']['password']);
        $this->assertSame(['Authorization' => 'secret'], $context['details']['headers']);
        $this->assertSame('hidden', $context['details']['nested']['api_key']);
        $this->assertSame('https://site.test/api?token=secret', $context['details']['nested']['url']);
        $this->assertSame('/wp-admin/admin.php?nonce=hidden', $context['location']);
    }

    public function test_rejects_anonymous_reports_and_another_players_ship(): void
    {
        $owner = self::factory()->user->create(['role' => 'subscriber']);
        $other = self::factory()->user->create(['role' => 'subscriber']);
        $ship = $this->tester->haveShip(['ownerId' => $owner]);
        $logs = $this->tester->fakeLogging();
        wp_set_current_user(0);
        $this->assertSame(401, $this->report(['event' => 'test'])->get_status());
        wp_set_current_user($other);
        $this->assertSame(403, $this->report(['event' => 'test', 'ship_id' => $ship->postId()])->get_status());
        $this->assertCount(0, $logs->getRecords());
    }

    public function test_expired_nonce_logs_only_the_server_denial_before_dispatch(): void
    {
        $logs = $this->tester->fakeLogging();
        $server = rest_get_server();
        $request = new WP_REST_Request('POST', '/helm/v1/telemetry/errors');
        $request->set_header('X-WP-Nonce', 'expired-secret');
        $request->set_body('{"event":"untrusted","details":{"password":"private"}}');
        $response = new WP_REST_Response(['code' => 'rest_cookie_invalid_nonce'], 403);

        $result = apply_filters('rest_post_dispatch', $response, $server, $request);

        $this->assertSame($response, $result);
        $this->assertSame(403, $result->get_status());
        $this->assertCount(1, $logs->getRecords());
        $this->assertSame([
            'event' => 'rest.access_denied',
            'route' => '/helm/v1/telemetry/errors',
            'method' => 'POST',
            'status' => 403,
            'code' => 'rest_cookie_invalid_nonce',
        ], $logs->getRecords()[0]->context);
    }

    public function test_denied_request_logging_is_limited_to_registered_helm_routes(): void
    {
        $logs = $this->tester->fakeLogging();
        $server = rest_get_server();
        $denied = new WP_REST_Response(['code' => 'rest_not_logged_in'], 401);
        foreach (['/wp/v2/users', '/helm/v1/unknown', '/helm/v1/broadcast/events'] as $route) {
            $request = new WP_REST_Request('POST', $route);
            apply_filters('rest_post_dispatch', $denied, $server, $request);
        }
        apply_filters('rest_post_dispatch', new WP_REST_Response(null, 200), $server, $request);
        $this->assertCount(1, $logs->getRecords());
        $this->assertSame('/helm/v1/broadcast/events', $logs->getRecords()[0]->context['route']);
        $this->assertSame(401, $logs->getRecords()[0]->context['status']);
    }

    public function test_bounds_payload_size_and_rate_without_logging_rejections(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $logs = $this->tester->fakeLogging();
        $this->assertSame(400, $this->report([])->get_status());
        $this->assertSame(413, $this->report([
            'event' => 'test',
            'details' => ['message' => str_repeat('x', 25000)],
        ])->get_status());
        for ($i = 0; $i < 20; $i++) {
            $this->assertSame(202, $this->report(['event' => 'test'])->get_status());
        }
        $this->assertSame(429, $this->report(['event' => 'test'])->get_status());
        $this->assertCount(20, $logs->getRecords());
    }
}
