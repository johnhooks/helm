<?php

declare(strict_types=1);

namespace Helm\Lib;

use DateTimeImmutable;

/** A single observation shared by all fields in a response or event. */
final readonly class ClockSample
{
    public function __construct(
        public DateTimeImmutable $real,
        public DateTimeImmutable $game,
        public int $speed,
    ) {
    }

    /** @return array{server_time: string, game_time: string, speed: int} */
    public function toArray(): array
    {
        return [
            'server_time' => $this->real->format(DATE_RFC3339_EXTENDED),
            'game_time' => $this->game->format(DATE_RFC3339_EXTENDED),
            'speed' => $this->speed,
        ];
    }

    /** Estimate eligibility. The queue may still be waiting to process the checkpoint. */
    public function realSecondsUntil(?DateTimeImmutable $deadline): ?int
    {
        if ($deadline === null) {
            return null;
        }

        $seconds = $deadline->getTimestamp() - $this->game->getTimestamp();
        return max(0, (int) ceil($seconds / $this->speed));
    }
}
