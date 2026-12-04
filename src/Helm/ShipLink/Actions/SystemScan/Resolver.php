<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\SystemScan;

use Helm\Core\ErrorCode;
use Helm\Discovery\Systems\DiscoveryService;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\Contracts\SystemCatalog;
use Helm\Discovery\Systems\ScanFocus;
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
        $findings = $this->advanceScan($ship, $focus, $runtime->workPerHour * $hours);
        $runtime->spent += $runtime->powerPerHour * $hours;
        $runtime->completed++;
        $quote = $this->rules->quote($ship, $focus, $findings['survey_work']);
        $previous = Result::fromArray($action->result ?? []);
        $result = Result::fromArray([
            ...$quote,
            ...($focus === ScanFocus::Survey ? $this->discoveries->surveyProgress($ship->getOwnerId(), $params->nodeId, true) : []),
            'survey_work' => $findings['survey_work'], 'spent_power' => $runtime->spent,
            'completed_cycles' => $runtime->completed,
            'discoveries' => [...($previous->discoveries ?? []), ...$findings['discoveries']],
        ]);
        $action->result = $result->toArray();
        $runtime->workPerHour = $quote['work_per_hour'];
        $runtime->powerPerHour = $quote['power_per_hour'];
        $runtime->powerAtStart = $level;
        $runtime->rechargePerHour = $ship->power()->getRegenRate();
        $action->runtime_state = $runtime->toArray();
        if ($focus === ScanFocus::Survey && $this->discoveries->surveyComplete($ship->getOwnerId(), (int) $ship->getState()->node_id, true)) {
            $result->surveyComplete = true;
            $result->stopReason = 'survey_complete';
            $action->fulfill($result->toArray());
            $action->deferred_until = null;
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
    private function advanceScan(Ship $ship, ScanFocus $focus, float $gain): array
    {
        $nodeId = (int) $ship->getState()->node_id;
        $userId = $ship->getOwnerId();
        $this->repository->lockSystem($nodeId);
        $work = $this->repository->scanWork($userId, $nodeId, $focus->value, true) + $gain;
        $this->repository->saveScanWork($userId, $nodeId, $focus->value, $work);
        $keys = array_column($this->repository->known($userId, $nodeId, true), 'key');
        $new = [];
        foreach ($this->catalog->candidates($nodeId) as $candidate) {
            if (!$focus->accepts($candidate['kind']) || in_array($candidate['key'], $keys, true)) {
                continue;
            }
            $threshold = $candidate['scan_work'][$focus->value];
            if ($work + 0.000001 < $threshold) {
                continue;
            }
            $observation = $this->discoveries->record($userId, $nodeId, $candidate);
            $new[] = $observation;
        }
        return ['discoveries' => $new, 'survey_work' => $work];
    }
}
