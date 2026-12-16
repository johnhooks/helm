<?php

declare(strict_types=1);

namespace Helm\Rest;

use Helm\Ships\ShipPost;
use Psr\Log\LoggerInterface;
use WP_Error;
use WP_HTTP_Response;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/** Browser diagnostics go to application logs, never ship action state. */
final class TelemetryController
{
    private const MAX_BODY_BYTES = 24576;
    private const MAX_REPORTS_PER_MINUTE = 20;

    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    public function register(): void
    {
        register_rest_route(Provider::REST_NAMESPACE, '/telemetry/errors', [
            'methods' => 'POST',
            'callback' => [$this, 'record'],
            'permission_callback' => [$this, 'permissions'],
            'args' => [
                'event' => ['type' => 'string', 'required' => true, 'minLength' => 1, 'maxLength' => 160],
                'client_time' => ['type' => 'string', 'maxLength' => 64],
                'location' => ['type' => 'string', 'maxLength' => 1000],
                'screen' => ['type' => 'string', 'maxLength' => 160],
                'browser' => ['type' => 'string', 'maxLength' => 512],
                'build' => ['type' => 'string', 'maxLength' => 80],
                'ship_id' => ['type' => 'integer', 'minimum' => 1],
                'details' => ['type' => 'object', 'default' => []],
            ],
        ]);
    }

    /**
     * WordPress can reject an expired nonce before any controller runs.
     * Record only the server decision, never the rejected client's report.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     */
    public function logDeniedRequest(
        WP_HTTP_Response $response,
        WP_REST_Server $server,
        WP_REST_Request $request,
    ): WP_HTTP_Response {
        $status = $response->get_status();
        if (
            !in_array($status, [401, 403], true)
            || !str_starts_with($request->get_route(), '/' . Provider::REST_NAMESPACE . '/')
        ) {
            return $response;
        }

        // Authentication may fail before WordPress sets the matched route.
        // Use the registered pattern so IDs and arbitrary paths stay out of logs.
        foreach (array_keys($server->get_routes(Provider::REST_NAMESPACE)) as $route) {
            if (!preg_match('@^' . $route . '$@i', $request->get_route())) {
                continue;
            }

            $data = $response->get_data();
            $this->logger->warning('Helm REST request denied', [
                'event' => 'rest.access_denied',
                'route' => $route,
                'method' => $request->get_method(),
                'status' => $status,
                'code' => is_array($data) && is_string($data['code'] ?? null) ? $data['code'] : null,
            ]);
            break;
        }

        return $response;
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    public function permissions(WP_REST_Request $request): bool|WP_Error
    {
        if (!is_user_logged_in()) {
            return new WP_Error('rest_not_logged_in', __('You must be logged in.', 'helm'), ['status' => 401]);
        }
        if ($request->has_param('ship_id')) {
            $ship = ShipPost::fromId((int) $request->get_param('ship_id'));
            if ($ship === null || $ship->ownerId() !== get_current_user_id()) {
                return new WP_Error('rest_forbidden', __('You do not own this ship.', 'helm'), ['status' => 403]);
            }
        }
        return true;
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    public function record(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        if (strlen($request->get_body()) > self::MAX_BODY_BYTES) {
            return new WP_Error(
                'helm.telemetry.too_large',
                __('Diagnostic report is too large.', 'helm'),
                ['status' => 413]
            );
        }
        $key = 'helm_telemetry_' . get_current_user_id() . '_' . intdiv(time(), 60);
        $count = (int) get_transient($key);
        if ($count >= self::MAX_REPORTS_PER_MINUTE) {
            return new WP_Error(
                'helm.telemetry.rate_limit',
                __('Too many diagnostic reports.', 'helm'),
                ['status' => 429]
            );
        }
        set_transient($key, $count + 1, 120);
        $this->logger->error('Browser error: {client_event}', [
            'event' => 'client.error',
            'client_event' => (string) $request->get_param('event'),
            'user_id' => get_current_user_id(),
            'ship_id' => $request->get_param('ship_id'),
            'client_time' => (string) $request->get_param('client_time'),
            'location' => (string) $request->get_param('location'),
            'screen' => (string) $request->get_param('screen'),
            'browser' => (string) $request->get_param('browser'),
            'client_build' => (string) $request->get_param('build'),
            'version' => defined('HELM_VERSION') ? HELM_VERSION : null,
            'details' => $request->get_param('details') ?? [],
        ]);
        return new WP_REST_Response(['accepted' => true], 202);
    }
}
