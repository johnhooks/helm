<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\SystemScan;

use Helm\ShipLink\Contracts\ActionHandler;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;

/** Retain committed work and findings; do not charge or award the unfinished interval. */
final class CancellationHandler implements ActionHandler
{
    public function handle(Action $action, Ship $ship): void
    {
        $result = Result::fromArray($action->result ?? []);
        $result->stopReason = 'player_stopped';
        $action->partial($result->toArray());
        $action->deferred_until = null;
    }
}
