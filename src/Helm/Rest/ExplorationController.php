<?php

declare(strict_types=1);

namespace Helm\Rest;

use Helm\Core\ErrorCode;
use Helm\Discovery\Systems\SystemExploration;
use Psr\Log\LoggerInterface;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class ExplorationController
{
    public function __construct(
        private readonly ShipPermissions $permissions,
        private readonly SystemExploration $exploration,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function register(): void
    {
        register_rest_route(Provider::REST_NAMESPACE, '/ships/(?P<id>\d+)/exploration', [
            'methods' => 'GET', 'callback' => [$this, 'show'],
            'permission_callback' => [$this->permissions, 'ship'],
            'args' => ['node_id' => ['type' => 'integer', 'minimum' => 1]],
        ]);
    }

    /** @param WP_REST_Request<array<string, mixed>> $request */
    public function show(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $nodeId = $request->get_param('node_id');
        $shipId = (int) $request->get_param('id');
        try {
            $data = $this->exploration->forShip($shipId, $nodeId === null ? null : (int) $nodeId);
        } catch (Throwable $error) {
            $this->logger->error('Operation {event} failed', [
                'event' => 'system.exploration_read_failed',
                'ship_id' => $shipId,
                'node_id' => $nodeId,
                'user_id' => get_current_user_id(),
                'exception' => $error,
            ]);
            return ErrorCode::SystemExplorationReadFailed->error(
                __('Unable to load system records.', 'helm'),
                ['status' => ErrorCode::SystemExplorationReadFailed->httpStatus()],
            );
        }

        return is_wp_error($data) ? $data : new WP_REST_Response($data, 200, ['Cache-Control' => 'private, no-store']);
    }
}
