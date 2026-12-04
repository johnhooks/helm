<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\Salvage;

/** Command intent, normalized once after strict launch validation. */
final class Params
{
    public function __construct(
        public readonly ?int $nodeId = null,
        public readonly ?string $discoveryKey = null,
    ) {
    }

    /** @param array<string, mixed> $params */
    public static function fromArray(array $params): self
    {
        return new self(
            nodeId: isset($params['node_id']) ? (int) $params['node_id'] : null,
            discoveryKey: isset($params['discovery_key']) ? (string) $params['discovery_key'] : null,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'node_id' => $this->nodeId,
            'discovery_key' => $this->discoveryKey,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
