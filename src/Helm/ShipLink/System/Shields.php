<?php

declare(strict_types=1);

namespace Helm\ShipLink\System;

use DateTimeImmutable;
use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\ShipLink\Contracts\Shields as ShieldsContract;
use Helm\ShipLink\Loadout;
use Helm\ShipLink\Models\ShipState;

/**
 * Shield system implementation.
 *
 * Shields are a regenerating defensive resource, using the "full_at"
 * timestamp pattern: shieldsFullAt indicates when shields will reach max.
 * If in the past, shields are at max. If in the future, we calculate
 * current strength based on regen rate.
 *
 * This system is read-only - it reports state and calculates values.
 * Ship is responsible for all mutations to ShipState.
 */
final class Shields implements ShieldsContract
{
    public function __construct(
        private ShipState $state,
        private Loadout $loadout,
        private readonly GameClock $gameClock,
    ) {
    }

    public function getCurrentStrength(?DateTimeImmutable $now = null): float
    {
        $now ??= $this->gameClock->now();

        if ($this->state->shields_full_at === null) {
            return $this->state->shields_max;
        }

        if ($now >= $this->state->shields_full_at) {
            return $this->state->shields_max;
        }

        $regenRate = $this->getRegenRate();
        $secondsUntilFull = $this->state->shields_full_at->getTimestamp() - $now->getTimestamp();
        $hoursUntilFull = $secondsUntilFull / 3600.0;
        $shieldsNeeded = $hoursUntilFull * $regenRate;

        return max(0.0, $this->state->shields_max - $shieldsNeeded);
    }

    public function getMaxStrength(): float
    {
        return $this->state->shields_max;
    }

    public function getRegenRate(): float
    {
        return $this->loadout->shield()->product()->rate ?? 0.0;
    }

    public function isDepleted(): bool
    {
        return $this->getCurrentStrength() <= 0.0;
    }

    public function getFullAt(): ?DateTimeImmutable
    {
        return $this->state->shields_full_at;
    }

    public function calculateShieldsFullAtAfterDamage(float $amount, ?DateTimeImmutable $now = null): DateTimeImmutable
    {
        $now ??= $this->gameClock->now();

        $current = $this->getCurrentStrength($now);
        return $this->calculateFullAtForLevel($current - $amount, $now);
    }

    public function calculateFullAtForLevel(float $level, DateTimeImmutable $now): DateTimeImmutable
    {
        $deficit = $this->state->shields_max - max(0.0, $level);

        if ($deficit <= 0) {
            return $now;
        }

        $regenRate = $this->getRegenRate();
        $hoursToFull = $deficit / $regenRate;
        $secondsToFull = (int) ceil($hoursToFull * 3600);

        return Date::addSeconds($now, $secondsToFull);
    }

    public function calculateDamageAbsorption(float $damage, ?DateTimeImmutable $now = null): array
    {
        $now ??= $this->gameClock->now();
        $current = $this->getCurrentStrength($now);

        if ($current >= $damage) {
            return ['absorbed' => $damage, 'overflow' => 0.0];
        }

        return ['absorbed' => $current, 'overflow' => $damage - $current];
    }
}
