<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\ScanRoute;

/**
 * Scan intent and origin context.
 */
final class Params
{
    public function __construct(
        /**
         * Submitted scan origin, validated against the ship position.
         */
        public readonly ?int $sourceNodeId = null,
        /**
         * Requested destination, fixed for the action lifetime.
         */
        public readonly ?int $targetNodeId = null,
        /**
         * Requested scan speed and cost mode; null uses normal intensity.
         */
        public readonly ?string $intensity = null,
    ) {
    }

    /**
     * @param array<string, mixed> $params
     */
    public static function fromArray(array $params): self
    {
        return new self(
            sourceNodeId: isset($params['source_node_id']) ? (int) $params['source_node_id'] : null,
            targetNodeId: isset($params['target_node_id']) ? (int) $params['target_node_id'] : null,
            intensity: isset($params['intensity']) ? (string) $params['intensity'] : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'source_node_id' => $this->sourceNodeId,
            'target_node_id' => $this->targetNodeId,
            'intensity' => $this->intensity,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
