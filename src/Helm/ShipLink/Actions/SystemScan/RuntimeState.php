<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\SystemScan;

/** Committed interval profile plus per-action accounting; discoveries are stored only in results. */
final class RuntimeState
{
    public function __construct(
        public int $cycleSeconds,
        public float $workPerHour,
        public float $powerPerHour,
        public float $rechargePerHour,
        public float $powerAtStart,
        public float $spent = 0.0,
        public int $completed = 0,
        public float $resourceRate = 0.0,
        public float $salvageRate = 0.0,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(...$data);
    }

    /** @return array<string, int|float> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
