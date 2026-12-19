<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

use DateTimeImmutable;
use DateTimeZone;
use Helm\Lib\Date;
use InvalidArgumentException;

/** A pilot's recorded knowledge of one object in a system. */
final readonly class Observation
{
    public DateTimeImmutable $discoveredAt;

    /** @param array<string, mixed> $details */
    public function __construct(
        public string $key,
        public DiscoveryKind $kind,
        public string $label,
        public array $details,
        DateTimeImmutable $discoveredAt,
    ) {
        if ($key === '' || $label === '') {
            throw new InvalidArgumentException('An observation requires a discovery key and label.');
        }

        // Keep the simulator and WordPress on the same UTC, whole-second clock.
        $this->discoveredAt = $discoveredAt->setTimezone(new DateTimeZone('UTC'))->setMicrosecond(0);
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        if (
            !is_string($data['key'] ?? null)
            || !is_string($data['kind'] ?? null)
            || !is_string($data['label'] ?? null)
            || !is_array($data['details'] ?? null)
            || !is_string($data['discovered_at'] ?? null)
        ) {
            throw new InvalidArgumentException('Invalid observation fields.');
        }

        $kind = DiscoveryKind::tryFrom($data['kind'])
            ?? throw new InvalidArgumentException('Unknown discovery kind.');
        $time = $data['discovered_at'];
        $at = str_contains($time, "\0") ? false : DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $time, new DateTimeZone('UTC'));
        if ($at === false || Date::toString($at) !== $time) {
            throw new InvalidArgumentException('Invalid observation time.');
        }

        return new self($data['key'], $kind, $data['label'], $data['details'], $at);
    }

    public function withWreckStatus(string $status): self
    {
        if ($this->kind !== DiscoveryKind::Wreck) {
            throw new InvalidArgumentException('Only a wreck has a salvage status.');
        }

        return new self(
            $this->key,
            $this->kind,
            $this->label,
            [...$this->details, 'status' => $status],
            $this->discoveredAt,
        );
    }

    /**
     * Scan results and stored JSON carry the finding without the separate discovery timestamp.
     * @return array{key: string, kind: string, label: string, details: array<string, mixed>}
     */
    public function toFinding(): array
    {
        return [
            'key' => $this->key,
            'kind' => $this->kind->value,
            'label' => $this->label,
            'details' => $this->details,
        ];
    }

    /** @return array{key: string, kind: string, label: string, details: array<string, mixed>, discovered_at: string} */
    public function toArray(): array
    {
        return [...$this->toFinding(), 'discovered_at' => Date::toString($this->discoveredAt)];
    }
}
