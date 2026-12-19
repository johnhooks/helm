<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\SystemScan;

use Helm\Discovery\Systems\Generation\SurveyCandidate;
use Helm\Discovery\Systems\ScanFocus;
use Helm\Discovery\Systems\SearchKind;
use Helm\ShipLink\Ship;

/** Production and simulator use the same rates. Work is measured in reference study hours. */
final class Rules
{
    public const CYCLE_SECONDS = 300;
    public const MAX_SCAN_DEPTH = 24.0;

    public function threshold(SurveyCandidate $candidate): float
    {
        return 1.0 + 0.25 * $candidate->surveyIndex;
    }

    /**
     * Shared scan depth drives a single power charge. Each specialty earns its own work.
     *
     * @return array{continuous: bool, cycle_seconds: int, work_per_hour: float, power_per_hour: float, sustained?: bool, endurance_seconds?: int, resource_rate?: float, salvage_rate?: float}
     */
    public function quote(Ship $ship, ScanFocus $focus, float $work = 0.0, ?float $level = null): array
    {
        $power = $ship->power();
        $output = $power->getOutputMultiplier();
        $sensors = $ship->sensors();
        $continuous = $focus === ScanFocus::System;
        $depth = $continuous ? min(self::MAX_SCAN_DEPTH, $work) : $work;
        $multiplier = $continuous ? $power->getScanDepthMultiplier() : 2.0;
        $base = $sensors->getSystemScanPowerPerHour() * $output ** 2;
        $draw = $this->draw($base, $multiplier, $depth);
        $efficiency = $continuous ? $power->getSustainedScanEfficiency() : null;
        if ($efficiency !== null) {
            $draw /= $efficiency;
            $budget = $power->getRegenRate();
            if ($draw > $budget) {
                // Draw is quadratic in output. Slow both searches and depth together.
                $output *= sqrt($budget / $draw);
                $draw = $budget;
            }
        }

        $quote = [
            'continuous' => $continuous,
            'cycle_seconds' => self::CYCLE_SECONDS,
            'work_per_hour' => $continuous ? $output : $sensors->getSystemScanWorkRate() * $output,
            'power_per_hour' => $draw,
        ];
        if ($continuous) {
            $quote['sustained'] = $efficiency !== null;
            if ($efficiency === null && $output > 0.0) {
                $seconds = $this->endurance(
                    $level ?? $power->getCurrentPower(),
                    $power->getMaxPower(),
                    $power->getRegenRate(),
                    $base,
                    $multiplier,
                    $depth,
                    $output,
                );
                if ($seconds !== null) {
                    $quote['endurance_seconds'] = $seconds;
                }
            }
            $quote['resource_rate'] = $sensors->getSystemScanWorkRate(SearchKind::Resources) * $output;
            $quote['salvage_rate'] = $sensors->getSystemScanWorkRate(SearchKind::Salvage) * $output;
        }
        return $quote;
    }

    private function draw(float $base, float $multiplier, float $depth): float
    {
        return $base * exp(log($multiplier) * $depth / self::MAX_SCAN_DEPTH);
    }

    /** Project only the changing part of the power curve, then solve the flat tail directly. */
    private function endurance(
        float $level,
        float $capacity,
        float $recharge,
        float $base,
        float $multiplier,
        float $depth,
        float $output,
    ): ?int {
        $hours = self::CYCLE_SECONDS / 3600;
        $elapsed = 0;
        while ($depth < self::MAX_SCAN_DEPTH) {
            $net = $this->draw($base, $multiplier, $depth) - $recharge;
            if ($net > 0 && $level <= $net * $hours) {
                return $elapsed + (int) ceil($level / $net * 3600);
            }
            $level = min($capacity, $level - $net * $hours);
            $depth += $output * $hours;
            $elapsed += self::CYCLE_SECONDS;
        }
        $net = $base * $multiplier - $recharge;
        return $net > 0 ? $elapsed + (int) ceil($level / $net * 3600) : null;
    }
}
