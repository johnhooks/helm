<?php

declare(strict_types=1);

namespace Tests\Wpunit\Logging;

use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\SearchProgress;
use Helm\Discovery\Systems\SearchKind;
use Helm\Database\Contracts\Transactions;
use Helm\Events\Contracts\EventDispatcher;
use Helm\Inventory\Contracts\InventoryRepository;
use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\Logging\Diagnostics;
use Helm\ShipLink\ActionFactory;
use Helm\ShipLink\ActionResolver;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\ClaimLostException;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\ShipFactory;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use RuntimeException;
use Tests\Support\WpunitTester;
use lucatume\WPBrowser\TestCase\WPTestCase;

/** @property WpunitTester $tester */
final class CheckpointTest extends WPTestCase
{
    private TestHandler $records;
    private int $shipId;
    private int $nodeId;

    public function set_up(): void
    {
        parent::set_up();
        Date::setTestNow(Date::now());
        $this->tester->haveOrigin();
        wp_set_current_user(1);
        $star = $this->tester->haveStar(['id' => 'DIAGNOSTIC', 'name' => 'Test system']);
        $this->nodeId = $this->tester->getNodeForStar($star)->id;
        $this->shipId = $this->tester->haveShip(['node_id' => $this->nodeId])->postId();
        $this->tester->fakeEventDispatcher([ActionFactory::class, ActionResolver::class]);
        $this->records = new TestHandler();
    }

    public function tear_down(): void
    {
        Date::setTestNow();
        parent::tear_down();
    }

    private function resolver(?EventDispatcher $events = null): ActionResolver
    {
        $logger = new Logger('checkpoint', [$this->records]);
        return new ActionResolver(
            helm(GameClock::class),
            helm()->getContainer(),
            helm(ActionRepository::class),
            helm(ShipStateRepository::class),
            helm(InventoryRepository::class),
            helm(ShipFactory::class),
            $events ?? helm(EventDispatcher::class),
            $logger,
            new Diagnostics($logger, true),
            helm(Transactions::class),
        );
    }

    public function test_overdue_intervals_are_frozen_separately_and_savepoints_are_unconfirmed(): void
    {
        $action = helm(ActionFactory::class)->create($this->shipId, ActionType::Survey, [
            'node_id' => $this->nodeId, 'focus' => 'system',
        ]);
        $due = $action->deferred_until;
        Date::setTestNow(Date::addSeconds($due, 600));
        $resolver = $this->resolver();
        $resolver->resolve($action->id);
        $resolver->resolve($action->id);
        [$first, $second] = $this->records->getRecords();
        $this->assertSame('action.checkpoint', $first->message);
        $this->assertSame('unknown', $first->context['outcome']);
        $this->assertSame($due->format(DATE_ATOM), $first->context['checkpoint_at']);
        $this->assertSame($first->context['next_checkpoint_at'], $second->context['checkpoint_at']);
        $this->assertNotSame($first->context['attempt_id'], $second->context['attempt_id']);
        $this->assertEqualsWithDelta(600, $first->context['game_lag_seconds'], 1);
        $this->assertEqualsWithDelta(300, $second->context['game_lag_seconds'], 1);
        $this->assertFalse($first->context['resources']['crossed']);
        $this->assertGreaterThan(0, $first->context['salvage']['threshold']);
        $this->assertEqualsWithDelta($first->context['resources']['work_after'], $second->context['resources']['work_before'], 1e-10);
        $this->assertSame(1, $first->context['after']['action']['completed_cycles']);
        $this->assertSame(2, $second->context['after']['action']['completed_cycles']);
        $this->assertSame($this->nodeId, $second->context['before']['ship']['node_id']);

        try {
            $resolver->resolve($action->id, $action);
            $this->fail('The old deadline must lose its claim.');
        } catch (ClaimLostException) {
            $this->assertSame('skipped', $this->records->getRecords()[2]->context['outcome']);
        }
    }

    public function test_failed_dispatch_rolls_back_and_retry_applies_the_same_deadline_once(): void
    {
        $action = helm(ActionFactory::class)->create($this->shipId, ActionType::Survey, [
            'node_id' => $this->nodeId, 'focus' => 'system',
        ]);
        Date::setTestNow($action->deferred_until);
        $events = $this->createMock(EventDispatcher::class);
        $events->method('dispatch')->willThrowException(new RuntimeException('Failed event write'));

        try {
            $this->resolver($events)->resolve($action->id, $action);
            $this->fail('A failed write should reach the worker.');
        } catch (RuntimeException $error) {
            $this->assertSame('Failed event write', $error->getMessage());
        }

        $retry = $this->resolver()->resolve($action->id, $action);
        [$failed, $success] = $this->records->getRecords();
        $this->assertSame('rolled_back', $failed->context['outcome']);
        $this->assertArrayNotHasKey('after', $failed->context);
        $this->assertSame($failed->context['checkpoint_at'], $success->context['checkpoint_at']);
        $this->assertSame(1, $retry->result['completed_cycles']);
    }

    public function test_actual_search_thresholds_and_awards_are_private_to_one_checkpoint(): void
    {
        $repository = helm(DiscoveryRepository::class);
        foreach (SearchKind::cases() as $kind) {
            $repository->saveProgress(1, $this->nodeId, $kind, new SearchProgress(nextWork: 0.01));
        }
        $action = helm(ActionFactory::class)->create($this->shipId, ActionType::Survey, [
            'node_id' => $this->nodeId, 'focus' => 'system',
        ]);
        Date::setTestNow($action->deferred_until);
        $result = $this->resolver()->resolve($action->id);
        $trace = $this->records->getRecords()[0]->context;
        foreach (SearchKind::cases() as $kind) {
            $progress = $repository->progress(1, $this->nodeId, $kind);
            $channel = $trace[$kind->value];
            $this->assertSame(0.01, $channel['threshold']);
            $this->assertTrue($channel['crossed']);
            $this->assertSame('generated', $channel['source']);
            $this->assertEqualsWithDelta($progress->nextWork, $channel['next_threshold'], 0.00001);
            $this->assertEqualsWithDelta($progress->work, $channel['gain'], 0.00001);
        }
        $this->assertCount(2, $result->result['discoveries']);
        $this->assertSame($result->result['spent_power'], $trace['interval']['spent_mj']);
        $this->assertStringNotContainsString('threshold', wp_json_encode($result->result));
        $this->assertStringNotContainsString('discoveries', wp_json_encode($trace));
    }
}
