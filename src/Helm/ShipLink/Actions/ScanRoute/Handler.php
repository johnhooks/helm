<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\ScanRoute;

use Helm\Core\ErrorCode;
use Helm\Database\QueryFailure;
use Helm\Lib\Date;
use Helm\Navigation\NavigationService;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\Contracts\ActionHandler;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;
use RuntimeException;

final class Handler implements ActionHandler
{
    public function __construct(
        private readonly Rules $rules,
        private readonly ActionRepository $actions,
        private readonly NavigationService $navigation,
    ) {
    }

    public function handle(Action $action, Ship $ship): void
    {
        $start = $action->created_at ?? $ship->now();
        $params = Params::fromArray($action->params);
        $origin = $params->sourceNodeId ?? 0;
        $target = $params->targetNodeId ?? 0;
        $state = new RuntimeState(sweepStartedAt: $start->getTimestamp());
        $result = new Result();
        try {
            $previous = $this->actions->findLatestScan($ship->getId(), $origin, $target);
        } catch (RuntimeException $error) {
            throw new ActionException(
                ErrorCode::NavigationScanHistoryReadFailed,
                __('Unable to load previous scan progress. Try again later.', 'helm'),
                $error
            );
        }

        if ($previous !== null && $previous->runtime_state !== null) {
            $prior = RuntimeState::fromArray($previous->runtime_state);
            $state->work = ($previous->result['stop_reason'] ?? null) === StopReason::PlayerStopped->value ? 0 : $prior->work;
            $result = Result::fromArray($previous->result ?? []);
        }
        if ($result->source($origin) === $target) {
            throw new ActionException(ErrorCode::NavigationAlreadyAtTarget, __('This scan has already discovered the destination. Travel along the known route.', 'helm'));
        }
        try {
            $distance = $this->navigation->calculateDistance($origin, $target);
            if ($distance === null) {
                throw new ActionException(ErrorCode::NavigationInvalidTarget, __('Scan destination is unavailable.', 'helm'));
            }
            $result->distanceLy = $distance;
            $action->params = $params->toArray();
            $public = [...$result->toArray(), 'stop_reason' => null];
            unset($public['error']);
            $action->result = $public;
            if (!$this->rules->prepare($state, $action, $ship, $start->getTimestamp())) {
                throw new ActionException(ErrorCode::NavigationInvalidTarget, __('Scan destination is unavailable.', 'helm'));
            }
        } catch (QueryFailure $error) {
            throw new ActionException(
                ErrorCode::NavigationNodeReadFailed,
                __('Unable to verify scan locations. Try again later.', 'helm'),
                $error
            );
        }
        $action->runtime_state = $state->toArray();
        $action->status = ActionStatus::Pending;
        $action->deferred_until = Date::addSeconds($start, $state->cycleSeconds);
    }
}
