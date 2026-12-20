<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions;

use Helm\Lib\Date;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;

/** Shared scheduling only; each resolver owns target locking and acquisition. */
final class AcquisitionCycle
{
    public function scheduleNext(Action $action, Ship $ship): void
    {
        $at = $action->deferred_until ?? $ship->now();
        $result = $action->result ?? [];
        $cost = (float) $result['power_cost'];
        if ($ship->power()->getCurrentPower($at) < $cost) {
            $this->stop($action, 'power_depleted');
            return;
        }
        // Pay for the next interval at its logical start, even during overdue catch-up.
        $ship->getState()->power_full_at = $ship->power()->calculatePowerFullAtAfterConsumption($cost, $at);
        $action->result = [...$result, 'spent_power' => (float) ($result['spent_power'] ?? 0.0) + $cost];
        $action->deferred_until = Date::addSeconds($at, (int) $result['cycle_seconds']);
    }

    public function stop(Action $action, string $reason, bool $fulfilled = false): void
    {
        $result = [...($action->result ?? []), 'stop_reason' => $reason];
        if ($fulfilled) {
            $action->fulfill($result);
        } else {
            $action->partial($result);
        }
        $action->deferred_until = null;
    }
}
