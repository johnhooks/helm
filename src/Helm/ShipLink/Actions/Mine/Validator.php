<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\Mine;

use Helm\Core\ErrorCode;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\DiscoveryKind;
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
    ) {
    }

    public function validate(Action $action, Ship $ship): void
    {
        $this->systems->validateContext($action, $ship, ['node_id', 'discovery_key', 'quantity']);
        $this->systems->validateKnownTarget($action, $ship, DiscoveryKind::Deposit);
        $quantity = $action->params['quantity'] ?? Rules::MAX_MINING_UNITS;
        if (!is_int($quantity) || $quantity < 1 || $quantity > Rules::MAX_MINING_UNITS) {
            throw new ActionException(ErrorCode::NavigationInvalidTarget, sprintf(__('Mine between 1 and %d units per cycle.', 'helm'), Rules::MAX_MINING_UNITS));
        }
        // Knowledge is private. Only inspect shared stock after authorizing the target.
        $params = Params::fromArray($action->params);
        try {
            $deposit = $this->repository->deposit((int) $params->nodeId, (string) $params->discoveryKey, true);
        } catch (RuntimeException $error) {
            $this->systems->failTargetRead($ship, $error);
        }
        if ($deposit === null) {
            throw new ActionException(ErrorCode::NavigationInvalidTarget, __('This deposit is no longer available.', 'helm'));
        }
        if ($deposit['remaining_units'] === 0) {
            throw new ActionException(ErrorCode::NavigationInvalidTarget, __('This deposit is exhausted. Choose another deposit.', 'helm'));
        }
        $action->params = $params->toArray();
    }
}
