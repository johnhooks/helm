<?php

declare(strict_types=1);

namespace Helm\Broadcasting;

use Helm\Broadcasting\Contracts\EventRepository;
use Helm\Database\Transaction;
use Psr\Log\LoggerInterface;
use Throwable;

/** Read committed outbox rows at request end; remote failure cannot roll back gameplay. */
final class ReverbPublisher
{
    /** @var array<int, string> */
    private array $pending = [];

    public function __construct(
        private readonly EventRepository $events,
        private readonly ReverbTransport $transport,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function queue(Event $event): void
    {
        if ($this->transport->enabled() && $event->id !== null) {
            $this->pending[$event->id] = $event->channel;
        }
    }

    public function flush(): void
    {
        if ($this->pending === []) {
            return;
        }
        try {
            if (Transaction::isActive()) {
                return;
            }
        } catch (Throwable $error) {
            $this->logger->warning('Realtime publication could not verify transaction state', [
                'event' => 'broadcast.publish_failed', 'exception' => $error,
            ]);
            return;
        }
        $pending = $this->pending;
        $this->pending = [];
        ksort($pending);
        $deadline = hrtime(true) + $this->transport->publishBudgetSeconds() * 1_000_000_000;
        foreach ($pending as $id => $channel) {
            if (hrtime(true) >= $deadline) {
                // Remaining records are already durable and will arrive through replay.
                $this->logger->warning('Realtime publication budget exhausted', [
                    'event' => 'broadcast.publish_deferred', 'broadcast_id' => $id,
                ]);
                break;
            }
            try {
                $event = $this->events->findAfterCursorForChannel($channel, $id - 1, 1)[0] ?? null;
                // A rollback leaves no matching delivery record.
                if ($event !== null && $event->id === $id) {
                    $this->transport->publish($event);
                }
            } catch (Throwable $error) {
                $this->logger->warning('Realtime broadcast failed for event {broadcast_id}', [
                    'event' => 'broadcast.publish_failed', 'broadcast_id' => $id,
                    'channel' => $channel, 'exception' => $error,
                ]);
                // Avoid spending another timeout on every queued event during an outage.
                break;
            }
        }
    }
}
