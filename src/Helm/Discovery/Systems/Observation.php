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
    public DateTimeImmutable $lastObservedAt;

    /** @param array<string, mixed> $details */
    public function __construct(
        public string $key,
        public DiscoveryKind $kind,
        public string $label,
        public array $details,
        DateTimeImmutable $discoveredAt,
        ?DateTimeImmutable $lastObservedAt = null,
    ) {
        if ($key === '' || $label === '') {
            throw new InvalidArgumentException('An observation requires a discovery key and label.');
        }

        // Keep the simulator and WordPress on the same UTC, whole-second clock.
        $utc = new DateTimeZone('UTC');
        $this->discoveredAt = $discoveredAt->setTimezone($utc)->setMicrosecond(0);
        $this->lastObservedAt = ($lastObservedAt ?? $discoveredAt)->setTimezone($utc)->setMicrosecond(0);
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
            || !is_string($data['last_observed_at'] ?? null)
        ) {
            throw new InvalidArgumentException('Invalid observation fields.');
        }

        $kind = DiscoveryKind::tryFrom($data['kind'])
            ?? throw new InvalidArgumentException('Unknown discovery kind.');
        return new self(
            $data['key'],
            $kind,
            $data['label'],
            $data['details'],
            self::timestamp($data['discovered_at']),
            self::timestamp($data['last_observed_at']),
        );
    }

    private static function timestamp(string $time): DateTimeImmutable
    {
        $at = str_contains($time, "\0") ? false : DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $time, new DateTimeZone('UTC'));
        if ($at === false || Date::toString($at) !== $time) {
            throw new InvalidArgumentException('Invalid observation time.');
        }

        return $at;
    }

    public function withReserves(int $units, DateTimeImmutable $at): self
    {
        if ($this->kind !== DiscoveryKind::Deposit || $units < 0) {
            throw new InvalidArgumentException('Expected a deposit with non-negative reserves.');
        }

        return new self(
            $this->key,
            $this->kind,
            $this->label,
            [...$this->details, 'last_observed_units' => $units],
            $this->discoveredAt,
            $at,
        );
    }

    public function withWreckStatus(string $status, DateTimeImmutable $at): self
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
            $at,
        );
    }

    /**
     * Scan results and stored JSON carry the finding without the separate timestamps.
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

    /** @return array{key: string, kind: string, label: string, details: array<string, mixed>, discovered_at: string, last_observed_at: string} */
    public function toArray(): array
    {
        return [
            ...$this->toFinding(),
            'discovered_at' => Date::toString($this->discoveredAt),
            'last_observed_at' => Date::toString($this->lastObservedAt),
        ];
    }
}
