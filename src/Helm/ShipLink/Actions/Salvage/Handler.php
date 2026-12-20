<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\Salvage;

use Helm\Core\ErrorCode;
use Helm\Lib\Date;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\Contracts\ActionHandler;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;

/** Prepay the first acquisition cycle and schedule its checkpoint. */
final class Handler implements ActionHandler
{
    public function __construct(private readonly Rules $rules)
    {
    }

    public function handle(Action $action, Ship $ship): void
    {
        $start = $action->created_at ?? $ship->now();
        $quote = $this->rules->quote();
        $cost = $quote['power_cost'];
        if ($ship->power()->getCurrentPower($start) < $cost) {
            throw new ActionException(ErrorCode::ShipInsufficientPower, __('Recharge before starting this operation.', 'helm'));
        }
        $ship->getState()->power_full_at = $ship->power()->calculatePowerFullAtAfterConsumption($cost, $start);
        $action->result = Result::fromArray([...$quote, 'continuous' => true, 'completed_cycles' => 0, 'spent_power' => $cost])->toArray();
        $action->status = ActionStatus::Pending;
        $action->deferred_until = Date::addSeconds($start, $quote['cycle_seconds']);
    }
}
