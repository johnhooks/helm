<?php

declare(strict_types=1);

namespace Helm\ShipLink\Contracts;

use Helm\Discovery\Systems\SearchKind;

/**
 * Sensor system contract.
 *
 * Handles scanning: route discovery, system surveys, and detection.
 * Range is calculated from sensor specs and core output.
 */
interface Sensors
{
    /** Reference study hours accumulated per operating hour, before core output. */
    public function getSystemScanWorkRate(?SearchKind $kind = null): float;

    /** Base in-system scanning draw in MJ/hour. */
    public function getSystemScanPowerPerHour(): float;

    /**
     * Get effective sensor range in light-years.
     *
     * Calculated from: baseRange × coreOutput
     */
    public function getRange(): float;

    /**
     * Get base sensor range before power scaling.
     */
    public function getBaseRange(): float;

    /** Base route-scanning draw in MJ/hour, before intensity and power mode. */
    public function getRouteScanPowerPerHour(): float;

    /**
     * Check if a target is within sensor range.
     */
    public function canScan(float $distanceLy): bool;

    /**
     * Get power cost for a route scan.
     */
    public function getRouteScanCost(float $distanceLy): float;

    /**
     * Get duration for a route scan in seconds.
     */
    public function getRouteScanDuration(float $distanceLy): int;

    /**
     * Legacy duration multiplier used by direct route diagnostics.
     * Continuous system scans use getSystemScanWorkRate instead.
     */
    public function getSurveyDurationMultiplier(): float;

    /**
     * Get base success chance for route scanning.
     *
     * Higher quality sensors have better first-hop discovery rates.
     */
    public function getScanSuccessChance(): float;
}
