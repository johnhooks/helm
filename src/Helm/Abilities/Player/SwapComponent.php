<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Lib\GameClock;
use Helm\Abilities\Support\LoadoutAccess;
use Helm\Abilities\Support\PlayerPermissions;
use Helm\Abilities\Support\Schemas;
use Helm\ShipLink\Resources\LoadoutResource;
use Helm\ShipLink\ShipFittingSlot;
use WP_Error;

final readonly class SwapComponent
{
    public function __construct(
        private readonly GameClock $gameClock,
        private LoadoutAccess $loadout,
        private PlayerPermissions $permissions,
    ) {
    }

    public function register(): void
    {
        wp_register_ability('helm/swap-component', [
            'label' => __('Swap a ship component', 'helm'),
            'description' => __('Install a compatible spare from this idle ship’s hold and return the displaced item to cargo. Supply the inventory ID and revision from inspect-loadout. Inspect again before retrying a conflict.', 'helm'),
            'category' => 'helm',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'ship_id' => ['type' => 'integer', 'minimum' => 1],
                    'inventory_id' => ['type' => 'integer', 'minimum' => 1],
                    'slot' => ['type' => 'string', 'enum' => array_column(ShipFittingSlot::required(), 'value')],
                    'revision' => ['type' => 'string', 'minLength' => 1],
                ],
                'required' => ['ship_id', 'inventory_id', 'slot', 'revision'],
                'additionalProperties' => false,
            ],
            'output_schema' => Schemas::loadout(),
            'execute_callback' => [$this, 'execute'],
            'permission_callback' => [$this->permissions, 'ship'],
            'meta' => [
                'show_in_rest' => true,
                'public' => true,
                'mcp' => ['public' => true],
                'annotations' => ['readonly' => false, 'destructive' => true, 'idempotent' => false],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    public function execute(array $input): array|WP_Error
    {
        $snapshot = $this->loadout->swap(
            (int) $input['ship_id'],
            (string) $input['revision'],
            (string) $input['slot'],
            (int) $input['inventory_id']
        );
        return $snapshot instanceof WP_Error ? $snapshot : (new LoadoutResource($snapshot, $this->gameClock))->resolve();
    }
}
