<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Abilities\Support\LoadoutAccess;
use Helm\Abilities\Support\PlayerPermissions;
use Helm\Abilities\Support\Schemas;
use Helm\ShipLink\CargoItem;
use Helm\ShipLink\Loadout;
use WP_Error;

final readonly class InspectCargo
{
    public function __construct(
        private LoadoutAccess $loadout,
        private PlayerPermissions $permissions,
    ) {
    }

    public function register(): void
    {
        $id = ['type' => 'integer', 'minimum' => 1];
        $item = [
            'inventory_id' => $id,
            'product_id' => $id,
            'type' => ['type' => 'string'],
            'label' => ['type' => 'string'],
            'quantity' => $id,
            'volume' => ['type' => 'number'],
            'life' => ['type' => ['integer', 'null']],
            'condition' => ['type' => ['number', 'null']],
        ];
        $output = Schemas::collection('items', [
            'type' => 'object',
            'properties' => $item,
            'required' => array_keys($item),
        ]);
        foreach (['capacity', 'used', 'free'] as $field) {
            $output['properties'][$field] = ['type' => 'number'];
            $output['required'][] = $field;
        }

        wp_register_ability('helm/inspect-cargo', [
            'label' => __('Inspect my cargo', 'helm'),
            'description' => __('List loose items, newest IDs first. Volumes and hold totals are in cubic metres. Condition is remaining life from 0 to 1 for components with a rated life.', 'helm'),
            'category' => 'helm',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'ship_id' => $id,
                    'page' => $id + ['default' => 1],
                    'per_page' => $id + ['default' => 20, 'maximum' => 100],
                ],
                'required' => ['ship_id'],
                'additionalProperties' => false,
            ],
            'output_schema' => $output,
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
        if ($snapshot instanceof WP_Error) {
            return $snapshot;
        }

        $page = (int) ($input['page'] ?? 1);
        $size = (int) ($input['per_page'] ?? 20);
        $capacity = (new Loadout($snapshot->fitted))->cargoCapacity();
        $total = count($snapshot->cargo);
        $items = array_slice($snapshot->cargo, ($page - 1) * $size, $size);
        return [
            'capacity' => $capacity,
            'used' => $snapshot->cargoUsed,
            'free' => $capacity - $snapshot->cargoUsed,
            'items' => array_map(static fn (CargoItem $item): array => $item->toArray(), $items),
            'page' => $page,
            'total' => $total,
            'has_more' => $page * $size < $total,
        ];
    }
}
