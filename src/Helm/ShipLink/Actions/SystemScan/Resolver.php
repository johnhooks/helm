<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\SystemScan;

use Helm\Logging\Checkpoint;
use DateTimeImmutable;
use Helm\Core\ErrorCode;
use Helm\Discovery\Systems\DiscoveryService;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\ScanFocus;
use Helm\Discovery\Systems\SearchKind;
use Helm\Discovery\Systems\SystemSearch;
use Helm\Lib\Date;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\Contracts\CheckpointHandler;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;
use RuntimeException;

final class Resolver implements CheckpointHandler
{
    public function __construct(
        private readonly DiscoveryService $discoveries,
        private readonly DiscoveryRepository $repository,
        private readonly SystemSearch $search,
        private readonly Rules $rules,
    ) {
    }

    public function handle(Action $action, Ship $ship, ?Checkpoint $trace = null): void
    {
        $params = Params::fromArray($action->params);
        $at = $action->deferred_until;
        if ($at === null || $at > $ship->now()) {
            return;
        }
        if ($ship->getState()->node_id !== $params->nodeId) {
            throw new ActionException(ErrorCode::NavigationInvalidTarget, __('The ship is no longer in the scanned system.', 'helm'));
        }
        $runtime = RuntimeState::fromArray($action->runtime_state ?? []);
        $hours = $runtime->cycleSeconds / 3600;
        $netDraw = $runtime->powerPerHour - $runtime->rechargePerHour;
        $exhausted = $netDraw > 0 && $runtime->powerAtStart <= $netDraw * $hours;
        if ($exhausted) {
            $hours = $runtime->powerAtStart / $netDraw;
        }
        $start = Date::addSeconds($at, -$runtime->cycleSeconds);
        $end = $exhausted ? Date::addSeconds($start, (int) ceil($hours * 3600)) : $at;
        $level = max(0.0, min($ship->power()->getMaxPower(), $runtime->powerAtStart - $netDraw * $hours));
        $ship->getState()->power_full_at = $ship->power()->calculatePowerFullAtForLevel($level, $end);
        $focus = $params->focus;
        $trace?->add('interval', [
            'start_at' => $start->format(DATE_ATOM),
            'powered_seconds' => $hours * 3600,
            'power_start_mj' => $runtime->powerAtStart,
            'draw_mj_per_hour' => $runtime->powerPerHour,
            'recharge_mj_per_hour' => $runtime->rechargePerHour,
            'spent_mj' => $runtime->powerPerHour * $hours,
            'power_end_mj' => $level,
            'exhausted' => $exhausted,
            'work_per_hour' => $runtime->workPerHour,
            'resources_per_hour' => $runtime->resourceRate,
            'salvage_per_hour' => $runtime->salvageRate,
        ]);
        $findings = $this->advanceScan($ship, $focus, $runtime, $hours, $end, $trace);
        $runtime->spent += $runtime->powerPerHour * $hours;
        $runtime->completed++;
        $quote = $this->rules->quote($ship, $focus, $findings['survey_work'], $level);
        $previous = Result::fromArray($action->result ?? []);
        $result = Result::fromArray([
            ...$quote,
            ...$findings,
            'spent_power' => $runtime->spent,
            'completed_cycles' => $runtime->completed,
            'discoveries' => [...($previous->discoveries ?? []), ...$findings['discoveries']],
        ]);
        $action->result = $result->toArray();
        $runtime->workPerHour = $quote['work_per_hour'];
        $runtime->resourceRate = $quote['resource_rate'] ?? 0.0;
        $runtime->salvageRate = $quote['salvage_rate'] ?? 0.0;
        $runtime->powerPerHour = $quote['power_per_hour'];
        $runtime->powerAtStart = $level;
        $runtime->rechargePerHour = $ship->power()->getRegenRate();
        $action->runtime_state = $runtime->toArray();
        if ($focus === ScanFocus::Survey && $result->surveyComplete) {
            $result->stopReason = 'survey_complete';
            $action->fulfill($result->toArray());
            $action->deferred_until = $end;
            return;
        }
        if ($exhausted) {
            $result->stopReason = 'power_depleted';
            $action->partial($result->toArray());
            $action->deferred_until = $end;
            return;
        }
        $action->deferred_until = Date::addSeconds($at, $runtime->cycleSeconds);
    }

    /**
     * Commit effort and only actual discoveries. Empty checkpoints produce no history rows.
     * @return array<string, mixed>
     */
    private function advanceScan(Ship $ship, ScanFocus $focus, RuntimeState $runtime, float $hours, DateTimeImmutable $end, ?Checkpoint $trace): array
    {
        $nodeId = (int) $ship->getState()->node_id;
        $userId = $ship->getOwnerId();
        $this->repository->lockSystem($nodeId);
        $work = $this->repository->addScanWork($userId, $nodeId, $focus->value, $runtime->workPerHour * $hours);
        $trace?->add('interval', ['work_after' => $work, 'work_gain' => $runtime->workPerHour * $hours]);
        if ($focus === ScanFocus::System) {
            $resources = $this->search->advance($userId, $nodeId, SearchKind::Resources, $runtime->resourceRate * $hours, $end, $trace);
            $salvage = $this->search->advance($userId, $nodeId, SearchKind::Salvage, $runtime->salvageRate * $hours, $end, $trace);
            $finds = [];
            foreach ([$resources['discovery'], $salvage['discovery']] as $discovery) {
                if ($discovery !== null) {
                    $finds[] = [
                        ...$discovery->toFinding(),
                        'elapsed_seconds' => $runtime->completed * $runtime->cycleSeconds + (int) ceil($hours * 3600),
                    ];
                }
            }
            return [
                'survey_work' => $work,
                'resource_work' => $resources['work'],
                'salvage_work' => $salvage['work'],
                'discoveries' => $finds,
            ];
        }

        $coverage = $this->discoveries->surveyCoverage($userId, $nodeId);
        $trace?->add('survey', ['known_before' => $coverage->progress()['survey_discovered']]);
        $new = [];
        $duplicates = [];
        foreach ($coverage->remaining() as $candidate) {
            if ($work + 0.000001 < $this->rules->threshold($candidate)) {
                continue;
            }
            $observation = $candidate->toObservation($end);
            if ($this->repository->remember($userId, $nodeId, $observation)) {
                $coverage->markKnown($candidate->key);
                $new[] = $observation->toFinding();
            } else {
                $duplicates[] = $candidate->key;
            }
        }

        // A different ship may have committed after our snapshot. Confirm exact identities
        // only for rows that already exist, without locking gaps for undiscovered bodies.
        if ($duplicates !== []) {
            $confirmed = $this->repository->knownKeys($userId, $nodeId, $duplicates, true);
            if ($confirmed !== $duplicates) {
                $conflicts = implode(', ', array_diff($duplicates, $confirmed));
                throw new RuntimeException("Conflicting discovery keys {$conflicts} for pilot {$userId} at node {$nodeId}.");
            }
            foreach ($confirmed as $key) {
                $coverage->markKnown($key);
            }
        }
        $trace?->add('survey', ['new' => count($new)] + $coverage->progress());
        return [...$coverage->progress(), 'survey_work' => $work, 'discoveries' => $new];
    }
}
