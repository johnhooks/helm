<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\Salvage;

/** Salvage pacing and launch cost, shared by previews and execution. */
final class Rules
{
    private const CYCLE_SECONDS = 60;
    private const POWER_COST = 3.0;

    /** @return array<string, mixed> */
    public function quote(): array
    {
        return ['cycle_seconds' => self::CYCLE_SECONDS, 'power_cost' => self::POWER_COST];
    }
}
