<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\ScanRoute;

use Helm\Logging\Checkpoint;
use Helm\Core\ErrorCode;
use Psr\Log\LoggerInterface;
use Helm\Lib\Date;
use Helm\Navigation\Contracts\RandomSource;
use Helm\Navigation\Contracts\UserEdgeRepository;
use Helm\Navigation\NavigationService;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\Contracts\CheckpointHandler;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;

final class Resolver implements CheckpointHandler
{
    public function __construct(
        private readonly Rules $rules,
        private readonly RandomSource $random,
        private readonly NavigationService $navigation,
        private readonly UserEdgeRepository $edges,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function handle(Action $action, Ship $ship, ?Checkpoint $trace = null): void
    {
        if ($action->status->isFinalState() || $action->deferred_until === null || $action->deferred_until > $ship->now()) {
            return;
        }
        $params = Params::fromArray($action->params);
        if (
            $action->runtime_state === null
            || $params->sourceNodeId === null
            || $params->sourceNodeId !== $ship->navigation()->getCurrentPosition()
            || $params->targetNodeId === null
        ) {
            $this->logger->warning('Scan {action_id} no longer matches its ship', [
                'event' => 'scan.invalid_state',
                'action_id' => $action->id,
                'ship_id' => $ship->getId(),
            ]);
            $action->fail(ErrorCode::ShipNoPosition->error(__('Scan no longer matches the ship position.', 'helm')));
            return;
        }
        $state = RuntimeState::fromArray($action->runtime_state);
        $context = [
            'action_id' => $action->id,
            'ship_id' => $ship->getId(),
        ];
        if ($trace !== null) {
            $context['attempt_id'] = $trace->attemptId();
            $trace->add('route', [
                'work_before' => $state->work,
                'required_work' => $state->requiredWork,
                'work_per_hour' => $state->workPerHour,
                'draw_mj_per_hour' => $state->powerPerHour,
                'cycle_seconds' => $state->cycleSeconds,
                'sweep_started_at' => $state->sweepStartedAt,
                'missed_sweeps' => $state->missedSweeps,
            ]);
        }
        $reason = ($ship->power()->getCurrentPower($action->deferred_until) < $state->powerPerHour * $state->cycleSeconds / 3600 ? StopReason::Resources : null);
        if ($reason !== null) {
            $this->finish($action, $state, $reason);
            return;
        }

        // Charge the scheduled cycle and add its captured work gain.
        $chance = Rules::nextChance($state, $action->deferred_until->getTimestamp());
        $cost = $state->powerPerHour * $state->cycleSeconds / 3600;
        $ship->getState()->power_full_at = $ship->power()->calculatePowerFullAtAfterConsumption($cost, $action->deferred_until);
        Rules::completeCheckpoint($state);
        $result = Result::fromArray($action->result ?? []);
        $source = $result->source($params->sourceNodeId);

        // Accumulated work determines the chance of discovering the next connection.
        $discovered = null;
        $reached = false;
        $revisited = false;
        $workAfter = $state->work;
        $sweepPhase = Rules::phase($state, $action->deferred_until->getTimestamp());
        $discoveryChance = Rules::chanceAt($state, $state->work, $action->deferred_until->getTimestamp());
        $discoveryRoll = $this->random->next();
        $trace?->add('route', [
            'source_node_id' => $source,
            'distance_ly' => $result->distanceLy,
            'work_tested' => $workAfter,
            'chance' => $discoveryChance,
            'sweep_fraction' => $sweepPhase,
            'success' => $discoveryRoll < $discoveryChance,
            'spent_mj' => $cost,
        ]);
        if ($discoveryRoll < $discoveryChance) {
            $phase = $this->navigation->scanNextHop(
                fromNodeId: $source,
                toNodeId: $params->targetNodeId,
                skill: $ship->navigation()->getSkill(),
                efficiency: 1.0,
                rollFirstHop: false,
            );
            if ($phase->node === null || $phase->edge === null) {
                $action->fail(ErrorCode::NavigationInvalidTarget->error(__('Scan destination is no longer available.', 'helm')));
                $action->runtime_state = $state->toArray();
                return;
            }
            if ($this->edges->upsert($ship->getOwnerId(), $phase->edge->id, $action->deferred_until)) {
                $state->newConnection = true;
            }
            $result = Result::fromArray($action->result ?? []);
            $revisited = in_array($phase->node->id, $result->path($params->sourceNodeId), true);
            $result->discoveries[] = [
                'discovered_node_id' => $phase->node->id,
                'discovered_edge_id' => $phase->edge->id,
            ];
            $action->result = $result->toArray();
            $state->work = 0;
            $state->sweepStartedAt = $action->deferred_until->getTimestamp();
            $discovered = $phase->node->id;
            $reached = $phase->complete;
            $trace?->add('route', [
                'node_id' => $discovered,
                'edge_id' => $phase->edge->id,
                'reached' => $reached,
                'revisited' => $revisited,
            ]);
            $this->logger->info('Scan {action_id} discovered node {node_id} through edge {edge_id}', $context + [
                'event' => 'scan.discovery',
                'cycle' => $state->completed,
                'node_id' => $phase->node->id,
                'edge_id' => $phase->edge->id,
            ]);
        }

        $this->logger->debug('Scan {action_id} processed cycle {cycle}', $context + [
            'event' => 'scan.cycle_processed',
            'cycle' => $state->completed,
            'checkpoint_at' => $action->deferred_until->format('c'),
            'work_after' => $workAfter,
            'sweep_fraction' => $sweepPhase,
            'discovery_chance' => $chance,
            'discovered_node_id' => $discovered,
            'cumulative_cost' => ['power' => $state->spent],
        ]);

        if ($reached) {
            $action->fulfill();
            $action->runtime_state = $state->toArray();
            return;
        }
        if ($revisited) {
            $this->finish($action, $state, StopReason::Revisited);
            return;
        }

        if ($discovered === null) {
            Rules::retuneAfterMiss($state, $action->deferred_until->getTimestamp());
        }
        if (!$this->rules->prepare($state, $action, $ship, $action->deferred_until->getTimestamp())) {
            $action->fail(ErrorCode::NavigationInvalidTarget->error(__('Scan destination is no longer available.', 'helm')));
            $action->runtime_state = $state->toArray();
            return;
        }
        $action->status = ActionStatus::Running;
        $action->deferred_until = Date::addSeconds(
            $action->deferred_until,
            $state->cycleSeconds,
        );
        $action->runtime_state = $state->toArray();
        $this->logger->debug('Scan {action_id} scheduled its next checkpoint', $context + [
            'event' => 'scan.scheduled',
            'cycle' => $state->completed + 1,
            'checkpoint_at' => $action->deferred_until->format('c'),
        ]);
    }

    private function finish(Action $action, RuntimeState $state, StopReason $reason): void
    {
        $this->logger->warning('Scan {action_id} stopped: {reason}', [
            'event' => 'scan.stopped',
            'action_id' => $action->id,
            'ship_id' => $action->ship_post_id,
            'cycle' => $state->completed,
            'reason' => $reason->value,
            'power_spent' => $state->spent,
        ]);
        $action->result = [...($action->result ?? []), 'stop_reason' => $reason->value];
        if ($reason === StopReason::Resources) {
            $action->fail(ErrorCode::ShipInsufficientPower->error($reason->message()));
        } elseif (($action->result['discoveries'] ?? []) !== []) {
            $action->partial($action->result ?? []);
        } else {
            // A completed attempt with no discoveries is not a technical failure.
            $action->fulfill();
        }
        $action->runtime_state = $state->toArray();
    }
}
