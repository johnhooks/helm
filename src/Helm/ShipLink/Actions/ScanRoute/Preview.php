<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\ScanRoute;

use DateTimeImmutable;
use Helm\Lib\Date;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Models\ShipState;
use Helm\ShipLink\Ship;
use Helm\ShipLink\System\Power;

/** Conditional forecast until the next discovery, without writes or random rolls.
 * @phpstan-type Point array{hours: float, power: float, chance: float, draw: float}
 * @phpstan-type Forecast array{distance_ly: float, initial_power: float, initial_draw: float, recharge_per_hour: float, stop_after_seconds: int|null, points: list<Point>}
 */
final class Preview
{
    public const HORIZON_SECONDS = 12 * 3600;

    public function __construct(
        private readonly Validator $validator,
        private readonly Handler $handler,
        private readonly Rules $rules,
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
        $this->validator->validate($action, $ship);
        $this->handler->handle($action, $ship);
        $state = RuntimeState::fromArray($action->runtime_state ?? []);
        $shadow = new ShipState($ship->getState()->toArray());
        $power = new Power($shadow, $ship->getLoadout());
        $initialPower = $power->getCurrentPower($now);
        $initialDraw = $state->powerPerHour;
        $distance = (float) ($action->result['distance_ly'] ?? 0);
        $points = [['hours' => 0.0, 'power' => $initialPower, 'chance' => 0.0, 'draw' => $initialDraw]];
        $survival = 1.0;
        $stop = null;
        $at = $started;
        while ($at + $state->cycleSeconds <= $started + self::HORIZON_SECONDS) {
            $at += $state->cycleSeconds;
            $due = new DateTimeImmutable('@' . $at);
            $cost = $state->powerPerHour * $state->cycleSeconds / 3600;
            $available = $power->getCurrentPower($due);
            if ($available < $cost) {
                $stop = $at - $started;
                $points[] = ['hours' => $stop / 3600.0, 'power' => $available, 'chance' => 1 - $survival, 'draw' => $state->powerPerHour];
                break;
            }
            $survival *= 1 - Rules::nextChance($state, $at);
            $shadow->power_full_at = $power->calculatePowerFullAtAfterConsumption($cost, $due);
            $points[] = ['hours' => ($at - $started) / 3600.0, 'power' => $power->getCurrentPower($due), 'chance' => 1 - $survival, 'draw' => $state->powerPerHour];
            Rules::completeCheckpoint($state);
            Rules::retuneAfterMiss($state, $at);
            // No discovery changes the connection, so its geometry stays captured.
            $this->rules->prepareInterval($state, $action, $ship, $at, $distance);
        }
        return [
            'distance_ly' => $distance,
            'initial_power' => $initialPower,
            'initial_draw' => $initialDraw,
            'recharge_per_hour' => $power->getRegenRate(),
            'stop_after_seconds' => $stop,
            'points' => $points,
        ];
    }
}
