<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Abilities\Support\ActionSubmission;
use Helm\Abilities\Support\Schemas;
use Helm\Abilities\Support\PlayerPermissions;
use Helm\ShipLink\ActionType;
use WP_Error;

final class ScanRoute
{
    public function __construct(
        private readonly ActionSubmission $submission,
        private readonly PlayerPermissions $permissions,
    ) {
    }

    public function register(): void
    {
        $id = ['type' => 'integer', 'minimum' => 1];
        $ship = ['ship_id' => $id];
        $target = $ship + ['target_node_id' => $id, 'source_node_id' => $id];
        $action = Schemas::action();

        wp_register_ability('helm/scan-route', [
            'label' => __('Submit a route scan', 'helm'),
            'description' => __('Queue a real route scan from your ship\'s current position. Optional source_node_id must match the ship position; omit it to use the current position. Busy-ship, timing, and power rules apply. Distant searches remain possible but may be impractically slow. Returns an action immediately; use get-action after deferred_until to check progress. Submission is not idempotent: do not blindly retry after a transport timeout; inspect the ship\'s current action first.', 'helm'),
            'category' => 'helm',
            'input_schema' => [
                'type' => 'object',
                'properties' => $target,
                'required' => ['ship_id', 'target_node_id'],
                'additionalProperties' => false,
            ],
            'output_schema' => $action,
            'execute_callback' => [$this, 'execute'],
            'permission_callback' => [$this->permissions, 'ship'],
            'meta' => [
                'show_in_rest' => true,
                'public' => true,
                'mcp' => ['public' => true],
                'annotations' => [
                    'readonly' => false,
                    'destructive' => true,
                    'idempotent' => false,
                ],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    public function execute(array $input): array|WP_Error
    {
        $params = ['target_node_id' => (int) $input['target_node_id']];
        if (isset($input['source_node_id'])) {
            $params['source_node_id'] = (int) $input['source_node_id'];
        }
        return $this->submission->submit((int) $input['ship_id'], ActionType::ScanRoute, $params);
    }
}
