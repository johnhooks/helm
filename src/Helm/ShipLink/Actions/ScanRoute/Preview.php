<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\ScanRoute;

use Helm\Lib\Date;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;
use Psr\Log\LoggerInterface;

/** Conditional forecast until the next discovery, without writes or random rolls.
 * @phpstan-type Point array{hours: float, power: float, chance: float, draw: float}
 * @phpstan-type Forecast array{
 *   distance_ly: float, retained_work: float, work_per_hour: float, initial_power: float, maximum_power: float, initial_draw: float,
 *   recharge_per_hour: float, stop_after_seconds: int|null, points: list<Point>
 * }
 */
final class Preview
{
    public const HORIZON_SECONDS = 12 * 3600;

    public function __construct(
        private readonly Validator $validator,
        private readonly Handler $handler,
        private readonly Rules $rules,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $params
     * @return Forecast
     */
    public function forecast(Ship $ship, array $params): array
    {
        $now = Date::now();
        $started = $now->getTimestamp();
        $action = new Action([
            'ship_post_id' => $ship->getId(),
            'type' => ActionType::ScanRoute,
            'params' => $params,
            'created_at' => $now,
        ]);
        // These handlers only initialize the detached action. No factory or resolver runs.
        try {
            $this->validator->validate($action, $ship);
            $this->handler->handle($action, $ship);
        } catch (ActionException $error) {
            if ($error->getPrevious() !== null) {
                $this->logger->error('Operation {event} failed', [
                    'event' => 'navigation.scan_preview_failed',
                    'ship_id' => $ship->getId(),
                    'source_node_id' => $ship->getState()->node_id,
                    'target_node_id' => $params['target_node_id'] ?? null,
                    'exception' => $error->getPrevious(),
                ]);
            }
            throw $error;
        }

        $state = RuntimeState::fromArray($action->runtime_state ?? []);
        $retainedWork = $state->work;
        $workPerHour = $state->workPerHour;
        $power = $ship->power();
        $initialPower = $power->getCurrentPower($now);
        $initialDraw = $state->powerPerHour;
        $distance = (float) ($action->result['distance_ly'] ?? 0);
        $recharge = $power->getRegenRate();
        $capacity = $power->getMaxPower();
        $growth = Rules::powerGrowthPerHour($ship, $distance);
        // Integrate recharge minus exponential draw, with overflow discarded at capacity.
        $netGain = static fn (float $hours): float => $recharge * $hours - $initialDraw
            * ($growth > 0 ? expm1($growth * $hours) / $growth : $hours);
        $peak = $recharge > $initialDraw
            ? ($growth > 0 && $initialDraw > 0 ? log($recharge / $initialDraw) / $growth : INF)
            : 0.0;
        $energy = static fn (float $hours): float => $initialPower + $netGain($hours)
            - max(0.0, $initialPower + $netGain(min($hours, $peak)) - $capacity);
        $draw = static fn (float $hours): float => $initialDraw * exp($growth * $hours);
        $endHours = self::HORIZON_SECONDS / 3600.0;
        $stop = null;
        if ($energy($endHours) <= 0) {
            $low = 0.0;
            $high = $endHours;
            // Locate continuous depletion; this is an estimate, not a backend checkpoint.
            for ($iteration = 0; $iteration < 48; $iteration++) {
                $middle = ($low + $high) / 2;
                if ($energy($middle) > 0) {
                    $low = $middle;
                } else {
                    $high = $middle;
                }
            }
            $endHours = $high;
            $stop = (int) ceil($endHours * 3600);
        }
        $points = [['hours' => 0.0, 'power' => $initialPower, 'chance' => 0.0, 'draw' => $initialDraw]];
        $survival = 1.0;
        $at = $started;
        while ($at + $state->cycleSeconds <= $started + $endHours * 3600) {
            $at += $state->cycleSeconds;
            $hours = ($at - $started) / 3600.0;
            $survival *= 1 - Rules::nextChance($state, $at);
            $points[] = [
                'hours' => $hours,
                'power' => max(0.0, $energy($hours)),
                'chance' => 1 - $survival,
                'draw' => $draw($hours),
            ];
            Rules::completeCheckpoint($state);
            Rules::retuneAfterMiss($state, $at);
            // No discovery changes the connection, so its geometry stays captured.
            $this->rules->prepareInterval($state, $action, $ship, $at, $distance);
        }
        if ($endHours > $points[array_key_last($points)]['hours']) {
            $points[] = [
                'hours' => $endHours,
                'power' => max(0.0, $energy($endHours)),
                'chance' => 1 - $survival,
                'draw' => $draw($endHours),
            ];
        }
        return [
            'distance_ly' => $distance,
            'retained_work' => $retainedWork,
            'work_per_hour' => $workPerHour,
            'initial_power' => $initialPower,
            'maximum_power' => $capacity,
            'initial_draw' => $initialDraw,
            'recharge_per_hour' => $power->getRegenRate(),
            'stop_after_seconds' => $stop,
            'points' => $points,
        ];
    }
}
