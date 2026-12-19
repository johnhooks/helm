<?php

declare(strict_types=1);

namespace Helm\Rest;

use Helm\Discovery\Systems\SystemExploration;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class ExplorationController
{
    public function __construct(
        private readonly ShipPermissions $permissions,
        private readonly SystemExploration $exploration,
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
        $data = $this->exploration->forShip($shipId, $nodeId === null ? null : (int) $nodeId);

        return is_wp_error($data) ? $data : new WP_REST_Response($data, 200, ['Cache-Control' => 'private, no-store']);
    }
}
