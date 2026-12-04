<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\Mine;

use Helm\Core\ErrorCode;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\Actions\SystemOperationValidator;
use Helm\ShipLink\Contracts\ActionValidator;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;

final class Validator implements ActionValidator
{
    public function __construct(private readonly SystemOperationValidator $systems)
    {
    }

    public function validate(Action $action, Ship $ship): void
    {
        $this->systems->validateContext($action, $ship, ['node_id', 'discovery_key', 'quantity']);
        $this->systems->validateKnownTarget($action, $ship, 'deposit');
        $quantity = $action->params['quantity'] ?? Rules::MAX_MINING_UNITS;
        if (!is_int($quantity) || $quantity < 1 || $quantity > Rules::MAX_MINING_UNITS) {
            throw new ActionException(ErrorCode::NavigationInvalidTarget, sprintf(__('Mine between 1 and %d units per cycle.', 'helm'), Rules::MAX_MINING_UNITS));
        }
        $action->params = Params::fromArray($action->params)->toArray();
    }
}
