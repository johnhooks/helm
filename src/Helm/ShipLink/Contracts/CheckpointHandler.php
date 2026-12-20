<?php

declare(strict_types=1);

namespace Helm\ShipLink\Contracts;

use Helm\Logging\Checkpoint;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;

/** A scheduled resolver can attach its decisions to the current attempt. */
interface CheckpointHandler extends ActionHandler
{
    public function handle(Action $action, Ship $ship, ?Checkpoint $trace = null): void;
}
