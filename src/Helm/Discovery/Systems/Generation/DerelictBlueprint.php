<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems\Generation;

use Helm\Inventory\LocationType;
use Helm\Inventory\Models\Item;
use Helm\ShipLink\Models\ShipState;
use Helm\Products\Models\Product;

/** Shared starting condition of a seeded derelict, independent of identity storage. */
final class DerelictBlueprint
{
    public function __construct(public readonly string $label, public readonly Product $product)
    {
    }

    public function state(int $shipId, int $nodeId): ShipState
    {
        $state = ShipState::defaults($shipId);
        $state->node_id = $nodeId;
        $state->power_max = 0.0;
        $state->shields_max = 0.0;
        $state->hull_integrity = 15.0;
        return $state;
    }

    public function module(int $shipId, int $nodeId, string $key): Item
    {
        return new Item([
            'user_id' => 0, 'product_id' => $this->product->id, 'location_type' => LocationType::Ship,
            'location_id' => $shipId, 'slot' => 'sensor', 'life' => $this->product->hp, 'usage_count' => 7,
            'meta' => ['origin' => 'seeded_derelict', 'origin_ref' => $nodeId . ':' . $key],
        ]);
    }
}
