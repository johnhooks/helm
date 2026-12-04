<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\SystemScan;

use Helm\Discovery\Systems\ScanFocus;

/** Scan origin and focus, fixed for the action lifetime after validation. */
final class Params
{
    public function __construct(
        public readonly ?int $nodeId = null,
        public readonly ScanFocus $focus = ScanFocus::Survey,
    ) {
    }

    /** @param array<string, mixed> $params */
    public static function fromArray(array $params): self
    {
        return new self(
            nodeId: isset($params['node_id']) ? (int) $params['node_id'] : null,
            focus: ScanFocus::from((string) ($params['focus'] ?? 'survey')),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'node_id' => $this->nodeId,
            'focus' => $this->focus->value,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
