<?php

declare(strict_types=1);

namespace Helm\Logistics;

use Helm\Logging\Checkpoint;
use Helm\Generation\ResourceType;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Inventory\Models\Item;
use Helm\Products\Contracts\ProductRepository;
use Helm\Products\Models\Product;
use RuntimeException;

/** Shared volume accounting for resources and loose equipment at an inventory location. */
final class CargoSpace
{
    public function __construct(
        private readonly InventoryRepository $inventory,
        private readonly ProductRepository $products,
    ) {
    }

    public function itemVolume(Item $item): float
    {
        $product = $this->products->find($item->product_id);
        if ($product === null) {
            throw new RuntimeException('Cargo product is missing.');
        }
        return self::volume($item, $product);
    }

    public function usedVolume(int $ownerId, LocationType $locationType, int $locationId): float
    {
        $items = $this->inventory->findAllCargoAtLocation($ownerId, $locationType, $locationId);
        $products = $this->products->findByIds(array_map(static fn (Item $item): int => $item->product_id, $items));
        $used = 0.0;
        foreach ($items as $item) {
            $product = $products[$item->product_id] ?? null;
            if ($product === null) {
                throw new RuntimeException('Cargo product is missing.');
            }
            $used += self::volume($item, $product);
        }
        return $used;
    }

    public static function volume(Item $item, Product $product): float
    {
        return (ResourceType::tryFrom($product->slug)?->volume() ?? $product->footprint) * $item->quantity;
    }

    public function canAccept(
        int $ownerId,
        LocationType $locationType,
        int $locationId,
        float $capacity,
        float $incomingVolume,
        ?Checkpoint $trace = null,
        bool $next = false,
    ): bool {
        $used = $this->usedVolume($ownerId, $locationType, $locationId);
        $fits = $used + $incomingVolume <= $capacity;
        $trace?->add($next ? 'next_batch' : 'batch', [
            'used_m3' => $used,
            'free_m3' => $capacity - $used,
            'incoming_m3' => $incomingVolume,
            'fits' => $fits,
        ]);
        return $fits;
    }
}
