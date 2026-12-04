<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\SystemScan;

use Helm\Discovery\Systems\ScanFocus;
use Helm\ShipLink\Ship;

/** Production and simulator use the same rates. Work is measured in reference study hours. */
final class Rules
{
    public const CYCLE_SECONDS = 300;
    public const DOUBLING_WORK = 24.0;

    /** @return array{continuous: bool, cycle_seconds: int, work_per_hour: float, power_per_hour: float} */
    public function quote(Ship $ship, ScanFocus $focus, float $work = 0.0): array
    {
        $output = $ship->power()->getOutputMultiplier();
        return [
            'continuous' => $focus !== ScanFocus::Survey,
            'cycle_seconds' => self::CYCLE_SECONDS,
            'work_per_hour' => $ship->sensors()->getSystemScanWorkRate($focus) * $output,
            'power_per_hour' => $ship->sensors()->getSystemScanPowerPerHour() * $output ** 2
                * exp(log(2) * min(1000.0, $work) / self::DOUBLING_WORK),
        ];
    }
}
