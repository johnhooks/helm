<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Abilities\Support\PlayerPermissions;
use Helm\ShipLink\Actions\Jump\DriveWatch;

final readonly class ListObservations
{
    public function __construct(private PlayerPermissions $permissions)
    {
    }

    public function register(): void
    {
        wp_register_ability('helm/list-observations', [
            'label' => __('List drive observations', 'helm'),
            'description' => __('Read the last 20 drive signals observed by this ship, newest first. A signal identifies the local node and time only.', 'helm'),
            'category' => 'helm',
            'input_schema' => [
                'type' => 'object',
                'properties' => ['ship_id' => ['type' => 'integer', 'minimum' => 1]],
                'required' => ['ship_id'],
                'additionalProperties' => false,
            ],
            'output_schema' => [
                'type' => 'object',
                'properties' => [
                    'observations' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'local_node' => ['type' => 'integer'],
                                'observed_at' => ['type' => 'string', 'format' => 'date-time'],
                            ],
                            'required' => ['local_node', 'observed_at'],
                            'additionalProperties' => false,
                        ],
                    ],
                ],
                'required' => ['observations'],
            ],
            'execute_callback' => [$this, 'execute'],
            'permission_callback' => [$this->permissions, 'ship'],
            'meta' => [
                'show_in_rest' => true,
                'public' => true,
                'mcp' => ['public' => true],
                'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $input
     * @return array{observations: list<array{local_node: int, observed_at: string}>}
     */
    public function execute(array $input): array
    {
        return ['observations' => DriveWatch::history(get_current_user_id(), (int) $input['ship_id'])];
    }
}
