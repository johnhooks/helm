<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\Core\ErrorCode;
use Helm\Exceptions\HelmException;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Inventory\Models\Item;
use Helm\Products\Contracts\ProductRepository;
use Helm\Products\ProductResource;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\Models\ShipState;
use Helm\ShipLink\Resources\ShipStateResource;

/** Ship state and owner inventory read together, without exposing cargo provenance. */
final class LoadoutSnapshot
{
    /**
     * @param array<string, FittedComponent> $fitted
     * @param array<int, FittedComponent> $spares
     * @param array<int, CargoItem> $cargo
     */
    private function __construct(
        public readonly ShipState $state,
        public readonly array $fitted,
        public readonly array $spares,
        public readonly float $cargoUsed,
        public readonly array $cargo,
    ) {
    }

    public static function read(
        int $shipId,
        int $owner,
        ShipStateRepository $states,
        InventoryRepository $inventory,
        ProductRepository $catalog,
        bool $lock = false,
    ): self {
        $state = $states->find($shipId);
        if ($state === null) {
            throw new HelmException(ErrorCode::LoadoutUnavailable, __('Ship state is unavailable. Refresh to try again.', 'helm'));
        }
        $items = $inventory->findAtLocation($owner, LocationType::Ship, $shipId, $lock);
        $products = $catalog->findByIds(array_map(static fn (Item $item): int => $item->product_id, $items));
        $fitted = [];
        $spares = [];
        $cargo = [];
        $used = 0.0;
        foreach ($items as $item) {
            $product = $products[$item->product_id] ?? null;
            if ($product === null || $item->quantity < 1) {
                throw new HelmException(ErrorCode::LoadoutUnavailable, __('Unable to verify cargo. Refresh to try again.', 'helm'));
            }
            if ($item->slot === null) {
                $cargo[$item->id] = new CargoItem($item, $product);
                $used += $cargo[$item->id]->volume;
                if ($item->quantity === 1 && ShipFittingSlot::tryFrom($product->type)?->isRequired()) {
                    $spares[$item->id] = new FittedComponent($item, $product);
                }
                continue;
            }
            $slot = ShipFittingSlot::tryFrom($item->slot);
            if (
                $item->location_type !== LocationType::Ship || $slot === null
                || isset($fitted[$item->slot]) || $item->quantity !== 1
                || ($slot->isRequired() && $slot->value !== $product->type)
            ) {
                throw new HelmException(ErrorCode::LoadoutUnavailable, __('Unable to verify the fitted components. Refresh to try again.', 'helm'));
            }
            $fitted[$item->slot] = new FittedComponent($item, $product);
        }
        foreach (ShipFittingSlot::required() as $slot) {
            if (!isset($fitted[$slot->value])) {
                throw new HelmException(ErrorCode::LoadoutUnavailable, __('A required ship system is missing.', 'helm'));
            }
        }
        ksort($fitted);
        ksort($spares);
        krsort($cargo);
        return new self($state, $fitted, $spares, $used, $cargo);
    }

    public function replacement(string $slot, int $inventoryId): ?FittedComponent
    {
        $spare = $this->spares[$inventoryId] ?? null;
        if (!isset($this->fitted[$slot]) || $spare === null || $spare->product()->type !== $slot) {
            return null;
        }

        return $spare->condition() > 0 ? $spare : null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $serialize = static function (FittedComponent $part): array {
            $item = $part->component();
            return [
                'id' => $item->id,
                'slot' => $item->slot,
                'product_id' => $item->product_id,
                'product' => (new ProductResource($part->product()))->resolve(),
                'life' => $item->life,
                'usage_count' => $item->usage_count,
                'condition' => $part->condition(),
                'created_at' => $item->created_at->format('c'),
                'updated_at' => $item->updated_at->format('c'),
            ];
        };
        $data = [
            'ship' => (new ShipStateResource($this->state))->resolve(),
            'volume' => Loadout::PIONEER_VOLUME,
            'cargo_used' => $this->cargoUsed,
            'fitted' => array_map($serialize, array_values($this->fitted)),
            'spares' => array_map($serialize, array_values($this->spares)),
        ];
        $data['revision'] = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        return $data;
    }
}
