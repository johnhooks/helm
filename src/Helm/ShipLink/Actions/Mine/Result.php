<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\Mine;

/** Backend-produced outcome. Failures retain the common REST error in extra fields. */
final class Result
{
    /**
     * @param array<string, mixed> $extra Existing fields, including the standard error payload.
     */
    public function __construct(
        public ?int $cycleSeconds = null,
        public ?float $powerCost = null,
        public ?int $maxQuantity = null,
        public ?string $resource = null,
        public ?int $quantity = null,
        public ?int $remainingUnits = null,
        public ?bool $continuous = null,
        public ?int $completedCycles = null,
        public ?float $spentPower = null,
        public ?string $stopReason = null,
        private readonly array $extra = [],
    ) {
    }

    /** @param array<string, mixed> $result */
    public static function fromArray(array $result): self
    {
        return new self(
            cycleSeconds: isset($result['cycle_seconds']) ? (int) $result['cycle_seconds'] : null,
            powerCost: isset($result['power_cost']) ? (float) $result['power_cost'] : null,
            maxQuantity: isset($result['max_quantity']) ? (int) $result['max_quantity'] : null,
            resource: isset($result['resource']) ? (string) $result['resource'] : null,
            quantity: isset($result['quantity']) ? (int) $result['quantity'] : null,
            remainingUnits: isset($result['remaining_units']) ? (int) $result['remaining_units'] : null,
            continuous: isset($result['continuous']) ? (bool) $result['continuous'] : null,
            completedCycles: isset($result['completed_cycles']) ? (int) $result['completed_cycles'] : null,
            spentPower: isset($result['spent_power']) ? (float) $result['spent_power'] : null,
            stopReason: isset($result['stop_reason']) ? (string) $result['stop_reason'] : null,
            extra: array_diff_key($result, array_flip(['continuous', 'completed_cycles', 'spent_power', 'stop_reason', 'cycle_seconds', 'power_cost', 'max_quantity', 'resource', 'quantity', 'remaining_units'])),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_merge($this->extra, array_filter([
            'continuous' => $this->continuous,
            'completed_cycles' => $this->completedCycles,
            'spent_power' => $this->spentPower,
            'stop_reason' => $this->stopReason,
            'cycle_seconds' => $this->cycleSeconds,
            'power_cost' => $this->powerCost,
            'max_quantity' => $this->maxQuantity,
            'resource' => $this->resource,
            'quantity' => $this->quantity,
            'remaining_units' => $this->remainingUnits,
        ], static fn (mixed $value): bool => $value !== null));
    }
}
