<?php

declare(strict_types=1);

namespace Tests\Wpunit\Broadcasting;

use Helm\Broadcasting\Contracts\EventRepository;
use Helm\Broadcasting\Event;
use Helm\Broadcasting\EventType;
use Helm\Broadcasting\ReverbPublisher;
use Helm\Broadcasting\ReverbSettings;
use Helm\Broadcasting\ReverbTransport;
use Helm\Database\Transaction;
use Helm\Pusher\Pusher;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Psr\Log\NullLogger;
use Psr\Log\LoggerInterface;
use RuntimeException;
use wpdb;

class ReverbPublisherTest extends WPTestCase
{
    private function event(int $id = 20): Event
    {
        return new Event(['id' => $id, 'channel' => 'private-ship.45',
            'type' => EventType::ShipActionUpdated, 'payload' => ['action' => ['id' => 10]]]);
    }

    public function test_socket_payload_is_the_same_canonical_envelope_as_replay(): void
    {
        $pusher = $this->createMock(Pusher::class);
        $event = $this->event();
        $pusher->expects($this->once())->method('trigger')->with(
            'private-ship.45',
            'helm.broadcast',
            $event->toPayload()
        );
        $transport = new ReverbTransport(new ReverbSettings('app', 'key', 'secret', 'relay.test'), $pusher);
        $transport->publish($event);
    }

    public function test_large_snapshots_become_fetch_hints(): void
    {
        $pusher = $this->createMock(Pusher::class);
        $event = $this->event();
        $event->payload = ['action' => ['id' => 10, 'result' => str_repeat('x', 9000)]];
        $pusher->expects($this->once())->method('trigger')->with(
            'private-ship.45',
            'helm.broadcast.available',
            ['cursor' => 20]
        );
        (new ReverbTransport(new ReverbSettings('app', 'key', 'secret', 'relay.test'), $pusher))->publish($event);
    }

    public function test_active_transactions_never_publish_and_rolled_back_rows_are_skipped(): void
    {
        $pusher = $this->createMock(Pusher::class);
        $pusher->expects($this->never())->method('trigger');
        $events = $this->createMock(EventRepository::class);
        $events->expects($this->once())->method('findAfterCursorForChannel')->with('private-ship.45', 19, 1)
            ->willReturn([]);
        $publisher = new ReverbPublisher(
            $events,
            new ReverbTransport(new ReverbSettings('app', 'key', 'secret', 'relay.test'), $pusher),
            new NullLogger()
        );
        $publisher->queue($this->event());
        Transaction::begin();
        try {
            $publisher->flush();
        } finally {
            Transaction::rollback();
        }
        $this->outsideHarnessTransaction(fn () => $publisher->flush());
    }

    public function test_remote_failure_does_not_fail_gameplay_or_delete_the_outbox(): void
    {
        $pusher = $this->createMock(Pusher::class);
        $pusher->expects($this->once())->method('trigger')->willThrowException(new RuntimeException('relay down'));
        $events = $this->createMock(EventRepository::class);
        $events->expects($this->once())->method('findAfterCursorForChannel')->willReturn([$this->event()]);
        $publisher = new ReverbPublisher(
            $events,
            new ReverbTransport(new ReverbSettings('app', 'key', 'secret', 'relay.test'), $pusher),
            new NullLogger()
        );
        $publisher->queue($this->event());
        $publisher->queue($this->event(21));
        $this->outsideHarnessTransaction(fn () => $publisher->flush());
    }

    public function test_publication_budget_defers_remaining_records_without_remote_calls(): void
    {
        $pusher = $this->createMock(Pusher::class);
        $pusher->expects($this->never())->method('trigger');
        $events = $this->createMock(EventRepository::class);
        $events->expects($this->never())->method('findAfterCursorForChannel');
        $settings = new ReverbSettings('app', 'key', 'secret', 'relay.test', publishBudgetSeconds: 1e-12);
        $publisher = new ReverbPublisher($events, new ReverbTransport($settings, $pusher), new NullLogger());
        $publisher->queue($this->event());
        $this->outsideHarnessTransaction(fn () => $publisher->flush());
    }

    public function test_json_escaping_overhead_also_uses_fetch_hints(): void
    {
        $pusher = $this->createMock(Pusher::class);
        $event = $this->event();
        $event->payload = ['action' => ['id' => 10, 'result' => str_repeat('"', 2200)]];
        $this->assertLessThan(8000, strlen(json_encode($event->toPayload(), JSON_THROW_ON_ERROR)));
        $pusher->expects($this->once())->method('trigger')->with(
            'private-ship.45',
            'helm.broadcast.available',
            ['cursor' => 20]
        );
        (new ReverbTransport(new ReverbSettings('app', 'key', 'secret', 'relay.test'), $pusher))->publish($event);
    }

    public function test_failed_transaction_detection_skips_publication_instead_of_exposing_pending_rows(): void
    {
        global $wpdb;
        $original = $wpdb;
        $database = $this->getMockBuilder(wpdb::class)->disableOriginalConstructor()
            ->onlyMethods(['get_var', 'query'])->getMock();
        $database->method('get_var')->willReturn(null);
        $database->method('query')->willReturn(false);
        $events = $this->createMock(EventRepository::class);
        $events->expects($this->never())->method('findAfterCursorForChannel');
        $pusher = $this->createMock(Pusher::class);
        $pusher->expects($this->never())->method('trigger');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            'Realtime publication could not verify transaction state',
            $this->callback(static fn (array $context): bool => $context['event'] === 'broadcast.publish_failed')
        );
        $publisher = new ReverbPublisher(
            $events,
            new ReverbTransport(new ReverbSettings('app', 'key', 'secret', 'relay.test'), $pusher),
            $logger
        );
        $publisher->queue($this->event());
        $wpdb = $database;
        try {
            $publisher->flush();
        } finally {
            $wpdb = $original;
        }
    }

    /** Keep the test harness transaction intact while simulating request-end detection. */
    private function outsideHarnessTransaction(callable $callback): void
    {
        global $wpdb;
        $original = $wpdb;
        $wpdb = $this->getMockBuilder(wpdb::class)->disableOriginalConstructor()->onlyMethods(['get_var'])->getMock();
        $wpdb->method('get_var')->willReturn('0');
        try {
            $callback();
        } finally {
            $wpdb = $original;
        }
    }
}
