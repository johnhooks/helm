<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\Inventory\Models\Item;
use Helm\Logistics\CargoSpace;
use Helm\Products\Models\Product;

/** A loose inventory row without ownership history or provenance. */
final readonly class CargoItem
{
    public float $volume;

    public function __construct(
        private Item $item,
        private Product $product,
    ) {
        $this->volume = CargoSpace::volume($item, $product);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'inventory_id' => $this->item->id,
            'product_id' => $this->product->id,
            'type' => $this->product->type,
            'label' => $this->product->label,
            'quantity' => $this->item->quantity,
            'volume' => $this->volume,
            'life' => $this->item->life,
            'condition' => $this->product->hp > 0 ? (new FittedComponent($this->item, $this->product))->condition() : null,
        ];
    }
}
