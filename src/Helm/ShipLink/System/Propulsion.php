<?php

declare(strict_types=1);

namespace Helm\ShipLink\System;

use Helm\ShipLink\Contracts\PowerSystem;
use Helm\ShipLink\Contracts\Propulsion as PropulsionContract;
use Helm\ShipLink\Loadout;

/**
 * Propulsion system implementation.
 *
 * Calculates jump range and duration based on drive specs and power output.
 * No hard-coded limits - range emerges from the power economics.
 *
 * This system is read-only - it reports state and calculates values.
 * Ship is responsible for all mutations to components.
 */
final class Propulsion implements PropulsionContract
{
    /**
     * Base jump duration in seconds per light-year at 1.0x amplitude.
     */
    private const BASE_SECONDS_PER_LY = 3600;

    /**
     * Departure power in MJ per light-year before drive consumption scaling.
     */
    private const BASE_POWER_PER_LY = 5.0;

    public function __construct(
        private Loadout $loadout,
        private PowerSystem $power,
    ) {
    }

    public function speedPerDay(): float
    {
        return $this->getEffectiveAmplitude() * DAY_IN_SECONDS / self::BASE_SECONDS_PER_LY;
    }

    public function getJumpDuration(float $distanceLy): int
    {
        $effectiveAmplitude = $this->getEffectiveAmplitude();
        $baseDuration = $distanceLy * self::BASE_SECONDS_PER_LY;

        // Higher amplitude = shorter duration
        return (int) ceil($baseDuration / $effectiveAmplitude);
    }

    public function getCoreDecayMultiplier(): float
    {
        return $this->loadout->drive()->product()->mult_b ?? 0.0;
    }

    public function getMaxRange(): float
    {
        // maxRange = sustain × outputMultiplier × performanceRatio
        return $this->getSustain()
            * $this->power->getOutputMultiplier()
            * $this->getPerformanceRatio();
    }

    public function canReach(float $distanceLy): bool
    {
        return $distanceLy <= $this->getMaxRange();
    }

    public function calculatePowerCost(float $distanceLy): float
    {
        return self::BASE_POWER_PER_LY * $distanceLy * $this->getConsumption();
    }

    public function calculateCoreCost(float $distanceLy): float
    {
        // Core cost = distance × core type multiplier × drive consumption
        return $distanceLy
            * ($this->loadout->core()->product()->mult_b ?? 0.0)
            * $this->getCoreDecayMultiplier();
    }

    public function getPerformanceRatio(): float
    {
        // performanceRatio = min(1.0, outputMultiplier / consumption)
        // When underpowered, drive underperforms
        $ratio = $this->power->getOutputMultiplier() / $this->getConsumption();
        return min(1.0, $ratio);
    }

    public function getSustain(): float
    {
        return $this->loadout->drive()->product()->range ?? 0.0;
    }

    public function getConsumption(): float
    {
        return $this->loadout->drive()->product()->mult_b ?? 0.0;
    }

    /**
     * Get effective amplitude (speed) accounting for power.
     *
     * effectiveAmplitude = baseAmplitude × outputMultiplier × performanceRatio
     */
    private function getEffectiveAmplitude(): float
    {
        return ($this->loadout->drive()->product()->mult_c ?? 0.0)
            * $this->power->getOutputMultiplier()
            * $this->getPerformanceRatio();
    }
}
