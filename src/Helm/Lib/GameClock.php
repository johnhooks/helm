<?php

declare(strict_types=1);

namespace Helm\Lib;

use DateTimeImmutable;
use Helm\Core\ErrorCode;
use Helm\Database\Transaction;
use Helm\Exceptions\HelmException;
use Helm\Origin\ClockState;
use Helm\Origin\Origin;
use Psr\Log\LoggerInterface;
use RuntimeException;

/** Convert real UTC into a continuous gameplay timeline shared by the Origin. */
final class GameClock
{
    private ?ClockState $state = null;

    public function __construct(
        private readonly Clock $clock,
        private readonly Origin $origin,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function now(): DateTimeImmutable
    {
        return $this->at($this->clock->now());
    }

    public function at(DateTimeImmutable $real): DateTimeImmutable
    {
        return $this->project($real, $this->state());
    }

    /** Diagnostic reads must never initialize the Origin or issue another query. */
    public function sampleIfLoaded(): ?ClockSample
    {
        return $this->state === null ? null : $this->sample();
    }

    public function sample(): ClockSample
    {
        $state = $this->state();
        $real = $this->clock->now();
        return new ClockSample($real, $this->project($real, $state), $state->speed);
    }

    public function state(): ClockState
    {
        try {
            return $this->state ??= $this->origin->clockState();
        } catch (RuntimeException $error) {
            throw $this->failure('read', $error);
        }
    }

    /** Sample after acquiring the lock and expose the new rate only after commit. */
    public function changeSpeed(int $speed): ClockState
    {
        try {
            return $this->state = Transaction::run(function () use ($speed): ClockState {
                $previous = $this->origin->clockState(forUpdate: true);
                $real = $this->clock->now();
                $game = $this->project($real, $previous);
                $state = new ClockState(self::micros($real), self::micros($game), $speed);
                $this->origin->saveClockState($state);

                return $state;
            });
        } catch (RuntimeException $error) {
            throw $this->failure('write', $error);
        }
    }

    private function project(DateTimeImmutable $real, ClockState $state): DateTimeImmutable
    {
        if ($state->speed === 1 && $state->realAnchor === $state->gameAnchor) {
            return $real;
        }

        $micros = $state->gameAnchor + (self::micros($real) - $state->realAnchor) * $state->speed;
        return $real->setTimestamp(intdiv($micros, 1000000))->setMicrosecond($micros % 1000000);
    }

    private static function micros(DateTimeImmutable $time): int
    {
        return $time->getTimestamp() * 1000000 + $time->getMicrosecond();
    }

    private function failure(string $operation, RuntimeException $error): HelmException
    {
        $this->logger->error('Origin clock {operation} failed', [
            'operation' => $operation,
            'exception' => $error,
        ]);

        return new HelmException(ErrorCode::ClockUnavailable, __('Game time is unavailable. Try again later.', 'helm'), $error);
    }
}
