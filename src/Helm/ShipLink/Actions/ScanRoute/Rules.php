<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\ScanRoute;

use Helm\Navigation\NavigationService;
use Helm\Navigation\NodeGenerator;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;
use DateTimeImmutable;

/** Rising sweeps with partial retention; no hard targeting range. */
final class Rules
{
    public const SWEEP_SECONDS = 3600;
    public const CHECKPOINT_SECONDS = 300;
    public const RETENTION = 0.85;
    public const CEILING = 0.6;
    public const MIN_DISCOVERY_CHANCE = 0.001;
    public const POWER_DOUBLING_HOURS = 8.0;

    public function __construct(
        private readonly NavigationService $navigation,
        private readonly NodeGenerator $generator,
    ) {
    }

    /** Capture the next checkpoint's work and draw without rewriting the current one. */
    public function prepare(RuntimeState $state, Action $action, Ship $ship, int $at): bool
    {
        $params = Params::fromArray($action->params);
        $source = Result::fromArray($action->result ?? [])->source($params->sourceNodeId ?? 0);
        $from = $this->navigation->getNode($source);
        $to = $this->navigation->getNode($params->targetNodeId ?? 0);
        $initial = $this->navigation->calculateDistance($params->sourceNodeId ?? 0, $params->targetNodeId ?? 0);
        if ($from === null || $to === null || $initial === null) {
            return false;
        }
        $legDistance = $from->distanceTo($to);
        if (!$this->generator->canDirectJump($from, $to, 7.0)) {
            $next = $this->generator->computeWaypoint($from, $to);
            $legDistance = sqrt(
                ($next['x'] - $from->x) ** 2 + ($next['y'] - $from->y) ** 2 + ($next['z'] - $from->z) ** 2
            );
        }
        // Catalog range is a performance scale, not a launch restriction.
        // Keep the original distance scale across connections to avoid cheap subdivision.
        $state->requiredWork = 12 + 20 * $legDistance * sqrt($initial)
            * (5 / max(0.1, $ship->sensors()->getRange())) ** 1.5
            * (1 + 0.4 * $this->generator->corridorDifficulty($from, $to));
        $this->prepareInterval($state, $action, $ship, $at, $initial);
        return true;
    }

    /** Capture operating values after geometry has been validated. */
    public function prepareInterval(
        RuntimeState $state,
        Action $action,
        Ship $ship,
        int $at,
        float $initialDistance
    ): void {
        $params = Params::fromArray($action->params);
        $intensity = match ($params->intensity) {
            'economy' => 0.5, 'fast' => 2.0, default => 1.0,
        };
        $output = $ship->power()->getPowerMode()->outputMultiplier();
        $state->workPerHour = 30 * max(0.1, $ship->navigation()->getSkill()) / 0.6
            * max(0.1, $ship->navigation()->getEfficiency()) / 0.7
            * max(0.1, $ship->sensors()->getScanSuccessChance()) / 0.7
            * $intensity * $output;
        // Fast scanning costs more per unit of work, not just more per hour.
        // The first interval is prepared before the action is inserted.
        $started = isset($action->created_at) ? $action->created_at->getTimestamp() : $at;
        $hours = max(0, $at - $started) / 3600;
        $state->powerPerHour = $ship->sensors()->getRouteScanPowerPerHour() * $intensity ** 2 * $output ** 2
            * exp($hours * self::powerGrowthPerHour($ship, $initialDistance));
        $state->cycleSeconds = min(
            self::CHECKPOINT_SECONDS,
            max(1, $state->sweepStartedAt + self::SWEEP_SECONDS - $at)
        );
    }

    /** Exponential growth coefficient shared by execution and the continuous preview. */
    public static function powerGrowthPerHour(Ship $ship, float $distance): float
    {
        return log(2) * $distance / max(0.1, $ship->sensors()->getRange()) / self::POWER_DOUBLING_HOURS;
    }

    /** Shared checkpoint bookkeeping for execution and a no-discovery forecast. */
    public static function completeCheckpoint(RuntimeState $state): void
    {
        $state->spent += $state->powerPerHour * $state->cycleSeconds / 3600;
        $state->completed++;
        $state->work += $state->workPerHour * $state->cycleSeconds / 3600;
    }

    public static function retuneAfterMiss(RuntimeState $state, int $at): void
    {
        if (self::phase($state, $at) >= 1) {
            $state->missedSweeps++;
            $state->work *= self::RETENTION;
            $state->sweepStartedAt = $at;
        }
    }

    public static function phase(RuntimeState $state, int $at): float
    {
        return max(0.0, min(1.0, ($at - $state->sweepStartedAt) / self::SWEEP_SECONDS));
    }

    /** Reference probability over ten minutes, converted to the scheduled interval. */
    public static function chanceAt(RuntimeState $state, float $work, int $at): float
    {
        $strength = self::CEILING * min(1.0, $work / max(1.0, $state->requiredWork)) ** 3;
        $reference = max(self::MIN_DISCOVERY_CHANCE, $strength * (0.25 + 0.75 * self::phase($state, $at) ** 3));
        return -expm1(log1p(-$reference) * $state->cycleSeconds / 600);
    }

    public static function nextChance(RuntimeState $state, int $due): float
    {
        return self::chanceAt($state, $state->work + $state->workPerHour * $state->cycleSeconds / 3600, $due);
    }

    /** @return array<string, mixed> */
    public static function progress(
        RuntimeState $state,
        Action $action,
        DateTimeImmutable $gameNow,
        ?StopReason $stopReason = null,
    ): array {
        $final = $action->status->isFinalState();
        $due = $action->deferred_until?->getTimestamp() ?? $state->sweepStartedAt;
        // Observing an overdue scan does not process work or advance its sweep.
        $last = $final ? $due : $due - $state->cycleSeconds;
        $now = $final ? $last : min($due, max($last, $gameNow->getTimestamp()));
        $phase = self::phase($state, $now);
        return [
            'cycle_seconds' => $state->cycleSeconds,
            'completed_cycles' => $state->completed,
            'cycle_number' => $final ? $state->completed : $state->completed + 1,
            'discovery_depth' => count($action->result['discoveries'] ?? []),
            'accumulated_work' => $state->work,
            'required_work' => $state->requiredWork,
            'work_progress' => min(1.0, $state->work / max(1.0, $state->requiredWork)),
            'sweep_started_at' => gmdate('c', $state->sweepStartedAt),
            'sweep_seconds' => self::SWEEP_SECONDS,
            'sweep_progress' => $phase,
            'missed_sweeps' => $state->missedSweeps,
            'retune_retention' => self::RETENTION,
            'estimated_peak_seconds' => $final ? null : max(0, $state->sweepStartedAt + self::SWEEP_SECONDS - $now),
            'discovery_chance' => $final ? null : self::nextChance($state, $due),
            'maximum_discovery_chance' => -expm1(log1p(-self::CEILING) * $state->cycleSeconds / 600),
            'next_cycle_cost' => ['power' => $final ? 0 : $state->powerPerHour * $state->cycleSeconds / 3600],
            'spent' => ['power' => $state->spent],
            'stop_reason' => $stopReason?->value,
            'stop_message' => $stopReason?->message(),
        ];
    }
}
