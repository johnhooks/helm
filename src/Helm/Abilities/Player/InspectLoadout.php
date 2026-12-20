<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Lib\GameClock;
use Helm\Abilities\Support\LoadoutAccess;
use Helm\Abilities\Support\PlayerPermissions;
use Helm\Abilities\Support\Schemas;
use Helm\ShipLink\Resources\LoadoutResource;
use WP_Error;

final readonly class InspectLoadout
{
    public function __construct(
        private readonly GameClock $gameClock,
        private LoadoutAccess $loadout,
        private PlayerPermissions $permissions,
    ) {
    }

    public function register(): void
    {
        wp_register_ability('helm/inspect-loadout', [
            'label' => __('Compare my ship components', 'helm'),
            'description' => __('Read installed components and compatible spares aboard. Each delta is the change from current readings if that item alone replaces its slot. Use inventory_id and revision for a refit.', 'helm'),
            'category' => 'helm',
            'input_schema' => [
                'type' => 'object',
                'properties' => ['ship_id' => ['type' => 'integer', 'minimum' => 1]],
                'required' => ['ship_id'],
                'additionalProperties' => false,
            ],
            'output_schema' => Schemas::loadout(),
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
     * @return array<string, mixed>|WP_Error
     */
    public function execute(array $input): array|WP_Error
    {
        $snapshot = $this->loadout->read((int) $input['ship_id']);
        return $snapshot instanceof WP_Error ? $snapshot : (new LoadoutResource($snapshot, $this->gameClock))->resolve();
    }
}
