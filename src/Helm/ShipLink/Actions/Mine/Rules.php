<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\Mine;

/** Mine pacing and launch cost, shared by previews and execution. */
final class Rules
{
    public const MAX_MINING_UNITS = 10;
    private const CYCLE_SECONDS = 60;
    private const POWER_COST = 2.0;

    /** @return array<string, mixed> */
    public function quote(): array
    {
        return ['cycle_seconds' => self::CYCLE_SECONDS, 'power_cost' => self::POWER_COST, 'max_quantity' => self::MAX_MINING_UNITS];
    }
}
