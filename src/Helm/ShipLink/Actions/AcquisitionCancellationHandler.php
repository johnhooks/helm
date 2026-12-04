<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions;

use Helm\ShipLink\Contracts\ActionHandler;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;

/** Keep committed cargo. The prepaid unfinished cycle yields no further acquisition. */
final class AcquisitionCancellationHandler implements ActionHandler
{
    public function __construct(private readonly AcquisitionCycle $cycle)
    {
    }

    public function handle(Action $action, Ship $ship): void
    {
        $this->cycle->stop($action, 'player_stopped');
    }
}
