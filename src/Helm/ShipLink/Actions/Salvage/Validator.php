<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\Salvage;

use Helm\Core\ErrorCode;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\DiscoveryKind;
use Helm\Discovery\Systems\SalvageEligibility;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Inventory\LocationType;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\Actions\SystemOperationValidator;
use Helm\ShipLink\Contracts\ActionValidator;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;
use RuntimeException;

final class Validator implements ActionValidator
{
    public function __construct(
        private readonly SystemOperationValidator $systems,
        private readonly DiscoveryRepository $repository,
        private readonly SalvageEligibility $salvageEligibility,
        private readonly InventoryRepository $inventory,
    ) {
    }

    public function validate(Action $action, Ship $ship): void
    {
        $this->systems->validateContext($action, $ship, ['node_id', 'discovery_key']);
        $this->systems->validateKnownTarget($action, $ship, DiscoveryKind::Wreck);
        // Check current supply before prepayment. The checkpoint still decides who gets the module.
        $params = Params::fromArray($action->params);
        $nodeId = (int) $params->nodeId;
        try {
            $wreck = $this->repository->wreck($nodeId, (string) $params->discoveryKey, true);
            $available = $wreck !== null && $this->salvageEligibility->allows($wreck, $nodeId)
                && $this->inventory->findAtLocation(0, LocationType::Ship, $wreck['ship_post_id'], true) !== [];
        } catch (RuntimeException $error) {
            $this->systems->failTargetRead($ship, $error);
        }
        if (!$available) {
            throw new ActionException(ErrorCode::NavigationInvalidTarget, __('This wreck is no longer available for salvage.', 'helm'));
        }
        $action->params = $params->toArray();
    }
}
