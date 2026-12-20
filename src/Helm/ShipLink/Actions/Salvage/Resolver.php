<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\Salvage;

use Helm\Logging\Checkpoint;
use Helm\Core\ErrorCode;
use Helm\Lib\Date;
use Helm\ShipLink\Actions\AcquisitionCycle;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\DiscoveryKind;
use Helm\Discovery\Systems\SalvageEligibility;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\Logistics\CargoSpace;
use Helm\Products\Contracts\ProductRepository;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\Actions\SystemOperationValidator;
use Helm\ShipLink\Contracts\CheckpointHandler;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;
use RuntimeException;

final class Resolver implements CheckpointHandler
{
    public function __construct(
        private readonly SystemOperationValidator $systems,
        private readonly DiscoveryRepository $repository,
        private readonly InventoryRepository $inventory,
        private readonly ProductRepository $products,
        private readonly CargoSpace $cargoSpace,
        private readonly AcquisitionCycle $cycle,
        private readonly SalvageEligibility $salvageEligibility,
    ) {
    }

    public function handle(Action $action, Ship $ship, ?Checkpoint $trace = null): void
    {
        if ($action->deferred_until === null || $action->deferred_until > $ship->now()) {
            return;
        }
        $params = Params::fromArray($action->params);
        if ($ship->getState()->node_id !== $params->nodeId) {
            throw new ActionException(ErrorCode::NavigationInvalidTarget, __('The ship is no longer at the discovery’s system.', 'helm'));
        }
        $key = $params->discoveryKey ?? '';
        $observation = $this->systems->knownTarget($ship, $key, DiscoveryKind::Wreck);
        $result = Result::fromArray($action->result ?? []);
        $result->completedCycles = ($result->completedCycles ?? 0) + 1;
        $nodeId = (int) $ship->getState()->node_id;
        $wreck = $this->repository->wreck($nodeId, $key, true);
        if ($wreck === null) {
            throw new RuntimeException('Discovered derelict is missing.');
        }
        $wreckId = (int) $wreck['ship_post_id'];
        $trace?->add('salvage', ['wreck_id' => $wreckId, 'discovery_key' => $key, 'awarded' => false]);
        // Recheck explicit eligibility against the current ship snapshot.
        if (!$this->salvageEligibility->allows($wreck, $nodeId)) {
            $observation = $observation->withWreckStatus($wreck['status'] === 'stripped' ? 'stripped' : 'unavailable', $action->deferred_until);
            $this->repository->updateObservation($ship->getOwnerId(), $nodeId, $observation);
            $result->items ??= [];
            $result->message = __('No salvage remains.', 'helm');
            $action->result = $result->toArray();
            $this->cycle->stop($action, $wreck['status'] === 'stripped' ? 'target_exhausted' : 'target_unavailable', $wreck['status'] === 'stripped');
            return;
        }
        $item = $this->inventory->findAtLocation(0, LocationType::Ship, $wreckId, true)[0] ?? null;
        if ($item === null) {
            $this->repository->setWreckStatus($nodeId, $key, 'stripped');
            $observation = $observation->withWreckStatus('stripped', $action->deferred_until);
            $this->repository->updateObservation($ship->getOwnerId(), $nodeId, $observation);
            $result->items ??= [];
            $result->message = __('No salvage remains.', 'helm');
            $action->result = $result->toArray();
            $this->cycle->stop($action, 'target_exhausted', true);
            return;
        }
        $product = $this->products->find($item->product_id);
        if ($product === null) {
            throw new RuntimeException('Salvage component is missing.');
        }
        if (
            !$this->cargoSpace->canAccept(
                $ship->getOwnerId(),
                LocationType::Ship,
                $ship->getId(),
                $ship->getLoadout()->cargoCapacity(),
                $this->cargoSpace->itemVolume($item),
                $trace,
            )
        ) {
            $action->result = $result->toArray();
            $this->cycle->stop($action, 'cargo_full');
            return;
        }
        $meta = $item->meta ?? [];
        $meta['salvaged_from_ship_id'] = $wreckId;
        $meta['owner_history'][] = ['user_id' => $ship->getOwnerId(), 'at' => Date::toString($action->deferred_until)];
        // Transfer the existing instance. Product version, life and usage are untouched.
        if (!$this->inventory->transfer($item, $ship->getOwnerId(), LocationType::Ship, $ship->getId(), null, $meta)) {
            throw new RuntimeException('Salvage transfer was not applied.');
        }
        $remaining = $this->inventory->findAtLocation(0, LocationType::Ship, $wreckId, true);
        $status = $remaining === [] ? 'stripped' : 'salvageable';
        $trace?->add('salvage', [
            'awarded' => true,
            'inventory_id' => $item->id,
            'product_id' => $product->id,
            'remaining' => count($remaining),
        ]);
        $this->repository->setWreckStatus($nodeId, $key, $status);
        $this->repository->updateObservation($ship->getOwnerId(), $nodeId, $observation->withWreckStatus($status, $action->deferred_until));
        $result->items = [...($result->items ?? []), ['inventory_id' => $item->id, 'product_id' => $product->id, 'label' => $product->label]];
        $result->wreckShipId = $wreckId;
        $action->result = $result->toArray();
        if ($remaining === []) {
            $this->cycle->stop($action, 'target_exhausted', true);
            return;
        }
        if (
            !$this->cargoSpace->canAccept(
                $ship->getOwnerId(),
                LocationType::Ship,
                $ship->getId(),
                $ship->getLoadout()->cargoCapacity(),
                $this->cargoSpace->itemVolume($remaining[0]),
                $trace,
                next: true,
            )
        ) {
            $this->cycle->stop($action, 'cargo_full');
            return;
        }
        $this->cycle->scheduleNext($action, $ship);
    }
}
