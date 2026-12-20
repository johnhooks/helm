<?php

declare(strict_types=1);

namespace Helm\Logging;

use Helm\ShipLink\Ship;
use Helm\Lib\GameClock;
use Helm\ShipLink\Models\Action;
use Psr\Log\LoggerInterface;
use Throwable;

/** Optional private events. Failure here must never trigger a gameplay retry. */
final readonly class Diagnostics
{
    public function __construct(private LoggerInterface $logger, public bool $enabled = false)
    {
    }

    public function initialPower(Ship $ship, Action $action): ?float
    {
        if (!$this->enabled) {
            return null;
        }

        try {
            return $ship->power()->getCurrentPower($action->created_at);
        } catch (Throwable) {
            return null;
        }
    }

    public function begin(Action $action, GameClock $clock): ?Checkpoint
    {
        if (!$this->enabled) {
            return null;
        }

        try {
            return new Checkpoint($this, $action, $clock->sampleIfLoaded());
        } catch (Throwable) {
            return null;
        }
    }

    /** @param array<string, mixed> $context */
    public function record(string $event, array $context): void
    {
        if (!$this->enabled) {
            return;
        }

        try {
            $this->logger->debug($event, ['event' => $event] + $context);
        } catch (Throwable) {
            // Reporting a broken logger through itself would recurse.
        }
    }
}
