<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\Salvage;

/** Backend-produced outcome. Failures retain the common REST error in extra fields. */
final class Result
{
    /**
     * @param list<array<string, mixed>>|null $items
     * @param array<string, mixed> $extra Existing fields, including the standard error payload.
     */
    public function __construct(
        public ?int $cycleSeconds = null,
        public ?float $powerCost = null,
        public ?array $items = null,
        public ?int $wreckShipId = null,
        public ?string $message = null,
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
            items: isset($result['items']) && is_array($result['items']) ? array_values($result['items']) : null,
            wreckShipId: isset($result['wreck_ship_id']) ? (int) $result['wreck_ship_id'] : null,
            message: isset($result['message']) ? (string) $result['message'] : null,
            continuous: isset($result['continuous']) ? (bool) $result['continuous'] : null,
            completedCycles: isset($result['completed_cycles']) ? (int) $result['completed_cycles'] : null,
            spentPower: isset($result['spent_power']) ? (float) $result['spent_power'] : null,
            stopReason: isset($result['stop_reason']) ? (string) $result['stop_reason'] : null,
            extra: array_diff_key($result, array_flip(['continuous', 'completed_cycles', 'spent_power', 'stop_reason', 'cycle_seconds', 'power_cost', 'items', 'wreck_ship_id', 'message'])),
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
            'items' => $this->items,
            'wreck_ship_id' => $this->wreckShipId,
            'message' => $this->message,
        ], static fn (mixed $value): bool => $value !== null));
    }
}
