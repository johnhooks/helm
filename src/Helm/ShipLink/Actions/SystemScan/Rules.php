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
    public const DOUBLING_WORK = 24.0;

    public function threshold(SurveyCandidate $candidate): float
    {
        return 1.0 + 0.25 * $candidate->surveyIndex;
    }

    /**
     * Shared scan depth drives a single power charge. Each specialty earns its own work.
     *
     * @return array{continuous: bool, cycle_seconds: int, work_per_hour: float, power_per_hour: float, resource_rate?: float, salvage_rate?: float}
     */
    public function quote(Ship $ship, ScanFocus $focus, float $work = 0.0): array
    {
        $output = $ship->power()->getOutputMultiplier();
        $sensors = $ship->sensors();
        $continuous = $focus === ScanFocus::System;
        $depth = $continuous ? min(self::DOUBLING_WORK, $work) : $work;
        $quote = [
            'continuous' => $continuous,
            'cycle_seconds' => self::CYCLE_SECONDS,
            'work_per_hour' => $continuous ? $output : $sensors->getSystemScanWorkRate() * $output,
            'power_per_hour' => $sensors->getSystemScanPowerPerHour() * $output ** 2
                * exp(log(2) * $depth / self::DOUBLING_WORK),
        ];
        if ($continuous) {
            $quote['resource_rate'] = $sensors->getSystemScanWorkRate(SearchKind::Resources) * $output;
            $quote['salvage_rate'] = $sensors->getSystemScanWorkRate(SearchKind::Salvage) * $output;
        }
        return $quote;
    }
}
