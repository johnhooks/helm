<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\ScanRoute;

/**
 * Persist discovery facts once; derive route views for public reads.
 *
 * @phpstan-type Discovery array{discovered_node_id: int, discovered_edge_id: int}
 */
final class Result
{
    /**
     * @param list<Discovery> $discoveries
     * @param array<string, mixed> $extra Stop outcome and optional error
     */
    public function __construct(
        public array $discoveries = [],
        public ?float $distanceLy = null,
        private readonly array $extra = [],
    ) {
    }

    /** @param array<string, mixed> $result */
    public static function fromArray(array $result): self
    {
        $discoveries = [];
        foreach ($result['discoveries'] ?? [] as $discovery) {
            $discoveries[] = [
                'discovered_node_id' => (int) $discovery['discovered_node_id'],
                'discovered_edge_id' => (int) $discovery['discovered_edge_id'],
            ];
        }
        return new self(
            discoveries: $discoveries,
            distanceLy: isset($result['distance_ly']) ? (float) $result['distance_ly'] : null,
            extra: array_intersect_key($result, array_flip(['stop_reason', 'error'])),
        );
    }

    public function source(int $origin): int
    {
        return $this->discoveries === [] ? $origin : $this->discoveries[count($this->discoveries) - 1]['discovered_node_id'];
    }

    /** @return list<int> */
    public function path(int $origin): array
    {
        return [$origin, ...array_column($this->discoveries, 'discovered_node_id')];
    }

    /**
     * Persist facts, never calculated progress or route projections.
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $result = [...$this->extra, 'discoveries' => $this->discoveries];
        if ($this->distanceLy !== null) {
            $result['distance_ly'] = $this->distanceLy;
        }
        return $result;
    }

    /** @return array<string, mixed> */
    public function toPublicArray(Params $params): array
    {
        $path = $this->path($params->sourceNodeId ?? 0);
        $discoveries = [];
        foreach ($this->discoveries as $index => $discovery) {
            $discoveries[] = [
                'from_node_id' => $path[$index],
                'target_node_id' => $params->targetNodeId,
                ...$discovery,
            ];
        }
        return [
            ...$this->toArray(),
            'path' => $path,
            'discoveries' => $discoveries,
            'discovered_edge_ids' => array_values(array_unique(array_column($this->discoveries, 'discovered_edge_id'))),
            'discovered_node_ids' => array_values(array_unique(array_column($this->discoveries, 'discovered_node_id'))),
        ];
    }
}
