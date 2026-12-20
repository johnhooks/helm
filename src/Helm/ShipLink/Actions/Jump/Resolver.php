<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\Jump;

use Helm\Logging\Checkpoint;
use Helm\Core\ErrorCode;
use Helm\Lib\Date;
use Helm\Navigation\UserEdge;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\Contracts\CheckpointHandler;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;
use Helm\ShipLog\DepartureLog;

/**
 * Resolves jump actions.
 *
 * Executes jump work and builds action result data as progress happens.
 */
final class Resolver implements CheckpointHandler
{
    public function __construct(
        private readonly ?DepartureLog $log = null,
    ) {
    }

    public function handle(Action $action, Ship $ship, ?Checkpoint $trace = null): void
    {
        if ($action->status->isFinalState() || ($action->deferred_until !== null && $action->deferred_until > $ship->now())) {
            return;
        }
        $params = Params::fromArray($action->params);
        $fromNodeId = $params->fromNodeId ?? 0;
        $targetNodeId = $params->targetNodeId;
        $route = $params->route;

        if (!is_array($route) || count($route) === 0 || $targetNodeId === null) {
            throw new ActionException(
                ErrorCode::NavigationNoRoute,
                __('Route plan is invalid', 'helm')
            );
        }

        $edges = $ship->navigation()->getRouteEdges($fromNodeId, $targetNodeId, $route);
        if (is_wp_error($edges)) {
            throw new ActionException(
                ErrorCode::NavigationNoRoute,
                __('Route can no longer continue', 'helm')
            );
        }

        $this->handleRouteLeg($action, $ship, $edges, $trace);
    }

    /**
     * Resolve one leg of a route-aware jump.
     *
     * @param list<UserEdge> $route
     */
    private function handleRouteLeg(Action $action, Ship $ship, array $route, ?Checkpoint $trace): void
    {
        $phaseDueAt = $action->deferred_until ?? $ship->now();
        $result = Result::fromArray($action->result ?? []);
        $phases = $result->phases ?? [];
        $phaseIndex = count($phases);

        if (!isset($route[$phaseIndex])) {
            $action->fulfill($result->toArray());
            return;
        }

        $leg = $ship->navigation()->getRouteLeg($route, $phaseIndex);
        if (is_wp_error($leg)) {
            throw new ActionException(
                ErrorCode::NavigationNoRoute,
                __('Route can no longer continue', 'helm')
            );
        }

        $coreCost = $ship->propulsion()->calculateCoreCost($leg->distance());
        $coreComponent = $ship->getLoadout()->core()->component();
        $currentCoreLife = $coreComponent->life ?? 0;

        $trace?->add('leg', [
            'index' => $phaseIndex,
            'edge_id' => $route[$phaseIndex]->edgeId,
            'from_node_id' => $leg->fromNodeId,
            'to_node_id' => $leg->toNodeId,
            'distance_ly' => $leg->distance(),
            'core_cost' => $coreCost,
            'core_before' => $currentCoreLife,
        ]);
        if ($coreCost > $currentCoreLife) {
            throw new ActionException(
                ErrorCode::ShipInsufficientCore,
                sprintf(
                    /* translators: %1$.1f: required core life, %2$.1f: available core life */
                    __('Core life too low for this jump (need %1$.1f, have %2$.1f)', 'helm'),
                    $coreCost,
                    $currentCoreLife
                )
            );
        }

        $newCoreLife = max(0, $currentCoreLife - (int) ceil($coreCost));

        $trace?->add('leg', ['core_after' => $newCoreLife]);
        $ship->getState()->node_id = $leg->toNodeId;
        $coreComponent->life = $newCoreLife;

        $phases[] = [
            'core_cost' => $coreCost,
            'core_before' => $currentCoreLife,
            'remaining_core_life' => $newCoreLife,
            'completed_at' => Date::toString($phaseDueAt),
            'due_at' => $phaseDueAt->format(DATE_ATOM),
        ];

        if ($phaseIndex === 0 && $action->id !== null) {
            $this->log?->record($action, $ship, $leg->fromNodeId);
        }

        $result->phases = $phases;
        $result->currentNodeId = $leg->toNodeId;
        $result->remainingCoreLife = $newCoreLife;
        $result->coreBefore = $currentCoreLife;
        $action->result = $result->toArray();

        if ($leg->nextEdge === null) {
            $this->log?->arrive($action, $ship, $leg->fromNodeId, $leg->toNodeId);
            $action->fulfill();
            return;
        }

        $powerCost = $ship->propulsion()->calculatePowerCost($leg->nextEdge->distance);
        $trace?->add('leg', ['next_cost_mj' => $powerCost]);
        if ($ship->power()->getCurrentPower($phaseDueAt) < $powerCost) {
            $this->log?->arrive($action, $ship, $leg->fromNodeId, $leg->toNodeId);
            $action->fail(ErrorCode::ShipInsufficientPower->error(__('Insufficient power to continue the route. Recharge before starting another jump.', 'helm')));
            return;
        }
        $ship->getState()->power_full_at = $ship->power()->calculatePowerFullAtAfterConsumption($powerCost, $phaseDueAt);

        $nextDuration = $ship->propulsion()->getJumpDuration($leg->nextEdge->distance);
        $trace?->add('leg', ['next_duration_seconds' => $nextDuration, 'reserved_mj' => $powerCost]);
        $action->status = ActionStatus::Running;
        $action->deferred_until = Date::addSeconds($phaseDueAt, $nextDuration);
    }
}
