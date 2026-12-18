<?php

declare(strict_types=1);

namespace Helm\ShipLog\Contracts;

use Helm\ShipLog\SystemHistory;
use Helm\ShipLog\VisitFacts;

/**
 * Write a short plain-text entry using only the supplied public facts.
 */
interface Narrator
{
    public function narrate(VisitFacts $story, SystemHistory $history = new SystemHistory()): string;
}
