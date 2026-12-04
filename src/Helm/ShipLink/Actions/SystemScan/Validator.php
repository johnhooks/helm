<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\SystemScan;

use Helm\Core\ErrorCode;
use Helm\Discovery\Systems\ScanFocus;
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
        $this->systems->validateContext($action, $ship, ['node_id', 'focus']);
        $focus = $action->params['focus'] ?? 'survey';
        if (!is_string($focus) || ScanFocus::tryFrom($focus) === null) {
            throw new ActionException(ErrorCode::NavigationInvalidTarget, __('Choose survey, resources or salvage scan focus.', 'helm'));
        }
        $action->params = Params::fromArray($action->params)->toArray();
    }
}
