<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\SystemScan;

use DateTimeImmutable;
use Helm\Core\ErrorCode;
use Helm\Discovery\Systems\DiscoveryService;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\Contracts\SystemCatalog;
use Helm\Discovery\Systems\ScanFocus;
use Helm\Discovery\Systems\SearchKind;
use Helm\Discovery\Systems\SystemSearch;
use Helm\Lib\Date;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\Contracts\ActionHandler;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;

final class Resolver implements ActionHandler
{
    public function __construct(
        private readonly DiscoveryService $discoveries,
        private readonly DiscoveryRepository $repository,
        private readonly SystemCatalog $catalog,
        private readonly SystemSearch $search,
        private readonly Rules $rules,
    ) {
    }

    public function handle(Action $action, Ship $ship): void
    {
        $params = Params::fromArray($action->params);
        $at = $action->deferred_until;
        if ($at === null || $at > Date::now()) {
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
        $findings = $this->advanceScan($ship, $focus, $runtime, $hours, $end);
        $runtime->spent += $runtime->powerPerHour * $hours;
        $runtime->completed++;
        $quote = $this->rules->quote($ship, $focus, $findings['survey_work']);
        $previous = Result::fromArray($action->result ?? []);
        $result = Result::fromArray([
            ...$quote,
            ...($focus === ScanFocus::Survey ? $this->discoveries->surveyProgress($ship->getOwnerId(), $params->nodeId, true) : []),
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
    private function advanceScan(Ship $ship, ScanFocus $focus, RuntimeState $runtime, float $hours, DateTimeImmutable $end): array
    {
        $nodeId = (int) $ship->getState()->node_id;
        $userId = $ship->getOwnerId();
        $this->repository->lockSystem($nodeId);
        $work = $this->repository->addScanWork($userId, $nodeId, $focus->value, $runtime->workPerHour * $hours);
        if ($focus === ScanFocus::System) {
            $resources = $this->search->advance($userId, $nodeId, SearchKind::Resources, $runtime->resourceRate * $hours, $end);
            $salvage = $this->search->advance($userId, $nodeId, SearchKind::Salvage, $runtime->salvageRate * $hours, $end);
            return [
                'survey_work' => $work,
                'resource_work' => $resources['work'],
                'salvage_work' => $salvage['work'],
                'discoveries' => array_values(array_filter([
                    $resources['discovery']?->toFinding(),
                    $salvage['discovery']?->toFinding(),
                ])),
            ];
        }

        $keys = array_column($this->repository->known($userId, $nodeId, true), 'key');
        $new = [];
        foreach ($this->catalog->candidates($nodeId) as $candidate) {
            $threshold = $this->rules->threshold($candidate);
            if ($work + 0.000001 < $threshold || in_array($candidate->key, $keys, true)) {
                continue;
            }
            $observation = $this->discoveries->record($userId, $nodeId, $candidate, $end);
            $new[] = $observation->toFinding();
        }
        return ['discoveries' => $new, 'survey_work' => $work];
    }
}
