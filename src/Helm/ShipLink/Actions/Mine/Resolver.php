<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\Mine;

use Helm\Logging\Checkpoint;
use Helm\Core\ErrorCode;
use Helm\ShipLink\Actions\AcquisitionCycle;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\DiscoveryKind;
use Helm\Generation\ResourceType;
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
        private readonly ProductRepository $products,
        private readonly CargoSpace $cargoSpace,
        private readonly AcquisitionCycle $cycle,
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
        $observation = $this->systems->knownTarget($ship, $key, DiscoveryKind::Deposit);
        $result = Result::fromArray($action->result ?? []);
        $result->completedCycles = ($result->completedCycles ?? 0) + 1;
        $nodeId = (int) $ship->getState()->node_id;
        $requested = $params->quantity;
        $deposit = $this->repository->deposit($nodeId, $key, true);
        if ($deposit === null) {
            throw new RuntimeException('Discovered deposit is missing.');
        }
        $quantity = min($requested, (int) $deposit['remaining_units']);
        $trace?->add('mining', [
            'resource' => $deposit['resource_slug'],
            'discovery_key' => $key,
            'requested' => $requested,
            'remaining_before' => (int) $deposit['remaining_units'],
            'offered' => $quantity,
            'awarded' => 0,
        ]);
        if ($quantity > 0) {
            $product = $this->products->findBySlug($deposit['resource_slug']);
            if ($product === null) {
                throw new RuntimeException('Resource catalog is missing.');
            }
            if (
                !$this->cargoSpace->canAccept(
                    $ship->getOwnerId(),
                    LocationType::Ship,
                    $ship->getId(),
                    $ship->getLoadout()->cargoCapacity(),
                    ResourceType::from($deposit['resource_slug'])->volume() * $quantity,
                    $trace,
                )
            ) {
                $action->result = $result->toArray();
                $this->cycle->stop($action, 'cargo_full');
                return;
            }
            $ship->cargo()->add($deposit['resource_slug'], $quantity);
            $this->repository->setRemainingUnits($nodeId, $key, (int) $deposit['remaining_units'] - $quantity);
        }
        $remaining = (int) $deposit['remaining_units'] - $quantity;
        $trace?->add('mining', ['awarded' => $quantity, 'remaining_after' => $remaining]);
        $this->repository->updateObservation(
            $ship->getOwnerId(),
            $nodeId,
            $observation->withReserves($remaining, $action->deferred_until),
        );
        $result->resource = $deposit['resource_slug'];
        $result->quantity = ($result->quantity ?? 0) + $quantity;
        $result->remainingUnits = $remaining;
        $action->result = $result->toArray();
        if ($remaining === 0) {
            $this->cycle->stop($action, 'target_exhausted', true);
            return;
        }
        $nextVolume = ResourceType::from($deposit['resource_slug'])->volume() * min($requested, $remaining);
        if (
            !$this->cargoSpace->canAccept(
                $ship->getOwnerId(),
                LocationType::Ship,
                $ship->getId(),
                $ship->getLoadout()->cargoCapacity(),
                $nextVolume,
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
