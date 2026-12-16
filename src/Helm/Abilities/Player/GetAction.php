<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Abilities\Support\Schemas;
use Helm\Abilities\Support\PlayerPermissions;
use Helm\ShipLink\ActionHistory;
use WP_Error;

final class GetAction
{
    public function __construct(
        private readonly ActionHistory $history,
        private readonly PlayerPermissions $permissions,
    ) {
    }

    public function register(): void
    {
        $id = ['type' => 'integer', 'minimum' => 1];
        $action = Schemas::action();

        wp_register_ability('helm/get-action', [
            'label' => __('Inspect my action', 'helm'),
            'description' => __('Read an action belonging to one of your ships, including status, public progress, and the next scheduled checkpoint. This read does not process or accelerate the action. Internal scan state and random rolls are never returned.', 'helm'),
            'category' => 'helm',
            'input_schema' => [
                'type' => 'object',
                'properties' => ['action_id' => $id],
                'required' => ['action_id'],
                'additionalProperties' => false,
            ],
            'output_schema' => $action,
            'execute_callback' => [$this, 'execute'],
            'permission_callback' => [$this->permissions, 'action'],
            'meta' => [
                'show_in_rest' => true,
                'public' => true,
                'mcp' => ['public' => true],
                'annotations' => [
                    'readonly' => true,
                    'destructive' => false,
                    'idempotent' => true,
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
        return $this->history->get((int) $input['action_id']);
    }
}
