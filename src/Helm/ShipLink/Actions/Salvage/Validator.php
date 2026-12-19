<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\Salvage;

use Helm\Discovery\Systems\DiscoveryKind;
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
        $this->systems->validateContext($action, $ship, ['node_id', 'discovery_key']);
        $this->systems->validateKnownTarget($action, $ship, DiscoveryKind::Wreck);
        $action->params = Params::fromArray($action->params)->toArray();
    }
}
