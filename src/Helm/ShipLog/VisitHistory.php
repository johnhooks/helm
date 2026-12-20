<?php

declare(strict_types=1);

namespace Helm\ShipLog;

use DateTimeImmutable;
use Helm\Lib\Date;
use Helm\ShipLink\Actions\ScanRoute\Params;
use Helm\ShipLink\Actions\ScanRoute\Result;
use Helm\ShipLink\Actions\ScanRoute\StopReason;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;

final readonly class VisitHistory
{
    public function __construct(private ActionRepository $actions)
    {
    }

    public function capture(Ship $ship, int $departure, int $origin, DateTimeImmutable $at): ?Visit
    {
        $pilot = $ship->getOwnerId();
        $history = $this->visit($ship->getId(), $departure);
        $facts = $this->facts($history, $origin, $pilot, $departure);
        if ($facts === null) {
            return null;
        }
        $previous = $history[0] ?? null;
        $arrival = $previous?->type === ActionType::Jump ? $previous->runtime_state['arrival'] ?? null : null;
        return new Visit(
            $departure,
            $ship->getId(),
            $ship->getName(),
            $pilot,
            get_userdata($pilot)->display_name ?? '',
            $origin,
            $arrival['from'] ?? null,
            (int) $ship->getState()->node_id,
            $arrival['at'] ?? null,
            Date::toString($at),
            [...array_column($history, 'id'), $departure],
            $facts,
        );
    }

    /** @param list<Action> $history Oldest first, including the inbound order when known. */
    public function facts(array $history, int $origin, int $pilot, int $departure): ?VisitFacts
    {
        $first = $arrival = false;
        $passages = $finds = $items = $empty = $failed = 0;
        $routes = $surveys = $recoveries = $deposits = [];
        $mining = false;
        $best = null;
        foreach ($history as $action) {
            $result = $action->result ?? [];
            if ($action->type === ActionType::Jump) {
                $entry = $action->runtime_state['arrival'] ?? [];
                if (($entry['node'] ?? null) === $origin && ($entry['pilot'] ?? null) === $pilot) {
                    $first = $entry['firstVisit'] === true;
                    $arrival = $entry['firstArrival'] === true;
                }
            }
            if (($action->params['node_id'] ?? null) === $origin) {
                if ($action->type === ActionType::Survey) {
                    $focus = $action->params['focus'] ?? 'survey';
                    $count = count($result['discoveries'] ?? []);
                    if ($count > 0) {
                        $finds += $count;
                        $empty += $surveys[$focus] ?? 0;
                        $surveys[$focus] = 0;
                    } elseif (($result['completed_cycles'] ?? 0) > 0) {
                        $surveys[$focus] = ($surveys[$focus] ?? 0) + 1;
                    }
                }
                if ($action->type === ActionType::Mine && isset($action->params['discovery_key'])) {
                    $key = $action->params['discovery_key'];
                    if (($result['quantity'] ?? 0) > 0) {
                        $mining = $mining || isset($deposits[$key]);
                    } elseif (($result['stop_reason'] ?? null) === 'cargo_full') {
                        $deposits[$key] = true;
                    }
                }
                if ($action->type === ActionType::Salvage && isset($action->params['discovery_key'])) {
                    $key = $action->params['discovery_key'];
                    $count = count($result['items'] ?? []);
                    if ($count > 0) {
                        $items += $count;
                        $failed += $recoveries[$key] ?? 0;
                        $recoveries[$key] = 0;
                    } elseif (isset($result['stop_reason'])) {
                        $recoveries[$key] = ($recoveries[$key] ?? 0) + 1;
                    }
                }
            }
            if ($action->type !== ActionType::ScanRoute || !$action->status->isFinalState()) {
                continue;
            }
            $params = Params::fromArray($action->params);
            $target = $params->targetNodeId;
            if ($params->sourceNodeId !== $origin || $target === null) {
                continue;
            }
            $route = $routes[$target] ?? ['attempts' => 0, 'power' => 0, 'misses' => 0, 'new' => false];
            $route['attempts']++;
            $route['power'] += (int) (($result['stop_reason'] ?? null) === StopReason::Resources->value);
            $route['misses'] += (int) ($action->runtime_state['missedSweeps'] ?? 0);
            $route['new'] = $route['new'] || ($action->runtime_state['newConnection'] ?? false) === true;
            $scan = Result::fromArray($result);
            if ($action->status !== ActionStatus::Fulfilled || $scan->discoveries === [] || $scan->source($origin) !== $target) {
                $routes[$target] = $route;
                continue;
            }

            // The final path already contains any waypoints from earlier attempts.
            unset($routes[$target]);
            if ($route['new']) {
                $passages++;
                if ($best === null || $route['attempts'] >= $best['attempts']) {
                    $best = $route + ['waypoints' => count($scan->discoveries) - 1];
                }
            }
        }
        if (!$first && !$arrival && !$mining && $passages === 0 && $finds === 0 && $items === 0) {
            return null;
        }
        return new VisitFacts(
            attempts: $best['attempts'] ?? 0,
            powerStops: $best['power'] ?? 0,
            missedSweeps: $best['misses'] ?? 0,
            waypoints: $best['waypoints'] ?? 0,
            voice: CaptainVoice::forPilot($pilot)->value,
            variation: crc32("entry:$departure"),
            firstVisit: $first,
            firstArrival: $arrival,
            discoveries: $finds,
            salvage: $items,
            passages: $passages,
            emptySurveys: $empty,
            failedRecoveries: $failed,
            miningRetry: $mining,
        );
    }

    /** @return list<Action> A rejected order without a transfer does not end a visit. */
    public function visit(int $shipId, int $before): array
    {
        $actions = [];
        do {
            $page = $this->actions->findForShipPaginated($shipId, before: $before);
            foreach ($page['actions'] as $action) {
                $actions[] = $action;
                if ($action->type === ActionType::Jump && isset($action->result['phases'][0])) {
                    break 2;
                }
                $before = $action->id;
            }
        } while ($page['has_more']);
        return array_reverse($actions);
    }
}
