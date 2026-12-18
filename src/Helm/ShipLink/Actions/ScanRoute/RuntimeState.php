<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\ScanRoute;

/** Sweep bookkeeping, scheduled operating values, and per-action accounting. */
final class RuntimeState
{
    public function __construct(
        public float $work = 0.0,
        public int $sweepStartedAt = 0,
        public float $spent = 0.0,
        public int $completed = 0,
        public int $cycleSeconds = 300,
        public float $workPerHour = 30.0,
        public float $powerPerHour = 0.0,
        public float $requiredWork = 1.0,
        public int $missedSweeps = 0,
        public bool $newConnection = false,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            work: (float) $data['work'],
            sweepStartedAt: (int) $data['sweepStartedAt'],
            spent: (float) $data['spent'],
            completed: (int) $data['completed'],
            cycleSeconds: (int) $data['cycleSeconds'],
            workPerHour: (float) $data['workPerHour'],
            powerPerHour: (float) $data['powerPerHour'],
            requiredWork: (float) $data['requiredWork'],
            missedSweeps: (int) ($data['missedSweeps'] ?? 0),
            newConnection: (bool) ($data['newConnection'] ?? false),
        );
    }

    /** @return array<string, float|int|bool> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
