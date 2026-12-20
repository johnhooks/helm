<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\SystemScan;

use Helm\Core\ErrorCode;
use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\DiscoveryService;
use Helm\Discovery\Systems\ScanFocus;
use Helm\Discovery\Systems\SurveyProgressChanged;
use Helm\Lib\Date;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\Contracts\ActionHandler;
use Helm\ShipLink\Actions\SystemOperationValidator;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;
use RuntimeException;

final class Handler implements ActionHandler
{
    public function __construct(
        private readonly Rules $rules,
        private readonly SystemOperationValidator $systems,
        private readonly DiscoveryRepository $discoveries,
        private readonly DiscoveryService $knowledge,
    ) {
    }

    public function handle(Action $action, Ship $ship): void
    {
        $start = $action->created_at ?? $ship->now();
        if ($ship->power()->getCurrentPower($start) <= 0.0) {
            throw new ActionException(ErrorCode::ShipInsufficientPower, __('Recharge before starting this operation.', 'helm'));
        }
        $params = Params::fromArray($action->params);
        $focus = $params->focus;
        $nodeId = (int) $ship->getState()->node_id;
        try {
            $this->discoveries->lockSystem($nodeId);
            $work = $this->discoveries->scanWork($ship->getOwnerId(), $nodeId, $focus->value, true);
            $progress = $focus === ScanFocus::Survey
                ? $this->knowledge->surveyCoverage($ship->getOwnerId(), $nodeId, lockedWork: $work)->progress()
                : $this->knowledge->searchWork($ship->getOwnerId(), $nodeId, true);
        } catch (SurveyProgressChanged $error) {
            throw new ActionException(
                ErrorCode::SystemSurveyConflict,
                __('Survey progress changed. Review the latest estimates before confirming again.', 'helm'),
                $error,
            );
        } catch (RuntimeException $error) {
            $this->systems->failTargetRead($ship, $error);
        }
        if ($progress['survey_complete'] ?? false) {
            throw new ActionException(
                ErrorCode::NavigationInvalidTarget,
                __('This system is already charted. Start a System Scan to search for deposits and wrecks.', 'helm')
            );
        }
        $quote = $this->rules->quote($ship, $focus, $work);
        $runtime = new RuntimeState(
            $quote['cycle_seconds'],
            $quote['work_per_hour'],
            $quote['power_per_hour'],
            $ship->power()->getRegenRate(),
            $ship->power()->getCurrentPower($start),
            resourceRate: $quote['resource_rate'] ?? 0.0,
            salvageRate: $quote['salvage_rate'] ?? 0.0,
        );
        $action->runtime_state = $runtime->toArray();
        $action->result = Result::fromArray([...$quote, ...$progress, 'survey_work' => $work, 'discoveries' => [], 'spent_power' => 0.0])->toArray();
        $action->status = ActionStatus::Pending;
        $action->deferred_until = Date::addSeconds($start, $runtime->cycleSeconds);
    }
}
