<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Abilities\Support\ActionSubmission;
use Helm\Abilities\Support\Schemas;
use Helm\Abilities\Support\PlayerPermissions;
use Helm\ShipLink\ActionType;
use WP_Error;

final class Jump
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
        $target = $ship + ['target_node_id' => $id];
        $action = Schemas::action();

        wp_register_ability('helm/jump', [
            'label' => __('Submit a jump', 'helm'),
            'description' => __('Queue a real jump along an explicit route of discovered edge IDs, in travel order, from from_node_id to target_node_id. Normal validation, resource costs, and scheduling apply. This is not a teleport. Returns an action immediately. Do not blindly retry after a transport timeout; inspect the ship\'s current action first.', 'helm'),
            'category' => 'helm',
            'input_schema' => [
                'type' => 'object',
                'properties' => $target + ['from_node_id' => $id, 'route' => ['type' => 'array', 'items' => $id, 'minItems' => 1, 'maxItems' => 500]],
                'required' => ['ship_id', 'target_node_id', 'from_node_id', 'route'],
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
        return $this->submission->submit((int) $input['ship_id'], ActionType::Jump, [
            'from_node_id' => (int) $input['from_node_id'],
            'target_node_id' => (int) $input['target_node_id'],
            'route' => $input['route'],
        ]);
    }
}
