<?php

declare(strict_types=1);

namespace Helm\ShipLog;

/** Private journal snapshot, immutable once the ship leaves. */
final readonly class Visit
{
    /** @param list<int> $actions */
    public function __construct(
        public int $jumpId,
        public int $shipId,
        public string $shipName,
        public int $pilotId,
        public string $pilotName,
        public int $node,
        public ?int $from,
        public int $to,
        public ?string $arrivedAt,
        public string $departedAt,
        public array $actions,
        public VisitFacts $facts,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [...get_object_vars($this), 'facts' => get_object_vars($this->facts)];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $data['facts'] = new VisitFacts(...$data['facts']);
        return new self(...$data);
    }
}
