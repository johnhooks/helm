<?php

declare(strict_types=1);

namespace Tests\Wpunit\ShipLink;

use Helm\CLI\ActionCommand;
use Helm\Database\LockUnavailableException;
use Helm\Database\Schema;
use Helm\Lib\Clock;
use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\Origin\Origin;
use Helm\ShipLink\WpdbActionRepository;
use Psr\Log\NullLogger;
use Helm\ShipLink\ActionProcessor;
use Helm\ShipLink\ActionResolver;
use Helm\ShipLink\ClaimLostException;
use Helm\ShipLink\Contracts\ShipStateRepository;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Models\Action;
use lucatume\WPBrowser\TestCase\WPTestCase;
use RuntimeException;
use Tests\Support\WpunitTester;
use wpdb;

/**
 * @property WpunitTester $tester
 */
class ActionQueueTest extends WPTestCase
{
    private ActionRepository $actions;
    private int $shipId;

    public function set_up(): void
    {
        parent::set_up();
        $this->tester->haveOrigin();
        $this->shipId = $this->tester->haveShip()->postId();
        $this->actions = helm(ActionRepository::class);
        Date::setTestNow('2030-01-01 00:00:01');
    }

    public function tear_down(): void
    {
        Date::setTestNow();
        parent::tear_down();
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function insert(array $overrides = []): Action
    {
        $action = new Action([
            'ship_post_id' => $this->shipId,
            'type' => ActionType::Jump,
            ...$overrides,
        ]);
        $this->assertTrue($this->actions->insert($action));

        return $action;
    }

    public function test_acceleration_only_advances_game_deadlines(): void
    {
        $now = Date::now();
        $clock = new GameClock(new Clock(), new Origin(), new NullLogger());
        $clock->changeSpeed(60);
        $this->actions = new WpdbActionRepository($clock);

        $due = Date::addSeconds($now, 300);
        $first = $this->insert(['deferred_until' => $due]);
        $second = $this->insert(['deferred_until' => $due]);
        $held = $this->insert(['deferred_until' => $due, 'processing_at' => $now]);
        $retry = $this->insert(['deferred_until' => $due, 'retry_at' => Date::addSeconds($now, 60)]);
        Date::advanceTestNow(4);
        $this->assertFalse($first->isReady(Date::now(), $clock->now()));
        $this->assertSame([], $this->actions->claimReady(10)->actions);

        Date::advanceTestNow(1);
        $this->assertTrue($first->isReady(Date::now(), $clock->now()));
        $this->assertTrue($this->actions->claim($first->id));
        $this->assertSame([$second->id], array_column($this->actions->claimReady(10)->actions, 'id'));
        $this->assertEquals(Date::now(), $this->actions->find($first->id)->processing_at);
        $this->assertFalse($held->isReady(Date::now(), $clock->now()));
        $this->assertFalse($retry->isReady(Date::now(), $clock->now()));

        Date::advanceTestNow(55);
        $this->assertTrue($this->actions->claim($retry->id));
        $this->assertFalse($this->actions->claim($held->id));
        Date::advanceTestNow(Action::LEASE_SECONDS - 59);
        $this->assertTrue($this->actions->claim($held->id));
        $this->assertFalse($this->actions->claim($first->id));
    }

    public function test_idle_poll_leaves_future_held_and_terminal_actions_alone(): void
    {
        $future = Date::addSeconds(Date::now(), 30);
        $actions = [
            $this->insert(['deferred_until' => $future]),
            $this->insert(['retry_at' => $future]),
            $this->insert(['processing_at' => Date::now()]),
            $this->insert(['status' => ActionStatus::Fulfilled]),
            $this->insert(['status' => ActionStatus::Running]),
        ];

        helm(ActionCommand::class)->run();
        foreach ($actions as $action) {
            $this->assertFalse($action->isReady());
            $this->assertFalse($this->actions->claim($action->id));
            $this->assertSame($action->status, $this->actions->find($action->id)->status);
        }

        Date::advanceTestNow(30);
        $this->assertTrue($this->actions->claim($actions[0]->id));
        $this->assertSame([$actions[1]->id], array_column($this->actions->claimReady(5)->actions, 'id'));
    }

    public function test_claim_does_not_block_another_worker_moving_a_locked_row_to_running(): void
    {
        global $wpdb;
        $original = $wpdb;
        $source = Schema::table(Schema::TABLE_SHIP_ACTIONS);
        $worker = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $other = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        // Prefix DDL with a comment so WPTestCase does not rewrite it to a temporary table.
        $worker->set_prefix('queue_' . bin2hex(random_bytes(6)) . '_');
        $table = $worker->prefix . Schema::TABLE_SHIP_ACTIONS;
        $moved = false;
        $overlap = static function (string $sql) use ($table, $other, &$moved): string {
            if (str_starts_with($sql, "UPDATE `{$table}` SET status")) {
                // The second worker already owns row 1. It needs a new idx_ready entry.
                $moved = $other->query("UPDATE {$table} SET status = 'running', processing_at = NOW() WHERE id = 1");
                $other->query('COMMIT');
            }
            return $sql;
        };
        try {
            $wpdb = $worker;
            $this->assertNotFalse($worker->query("/* Shared across test connections */ CREATE TABLE {$table} LIKE {$source}"));
            $this->assertNotFalse($worker->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ'));
            $this->assertNotFalse($other->query('SET SESSION innodb_lock_wait_timeout = 1'));
            $this->insert(['type' => ActionType::Salvage]);
            $second = $this->insert(['type' => ActionType::Salvage, 'ship_post_id' => $this->shipId + 1]);
            $this->assertNotFalse($other->query('START TRANSACTION'));
            $this->assertSame('1', $other->get_var("SELECT id FROM {$table} WHERE id = 1 FOR UPDATE"));
            add_filter('query', $overlap);
            $claims = $this->actions->claimReady(1);
            $this->assertSame([$second->id], array_column($claims->actions, 'id'));
            $this->assertSame(1, $moved, $other->last_error);
        } finally {
            remove_filter('query', $overlap);
            $wpdb = $original;
            $other->close();
            $worker->query("/* Shared across test connections */ DROP TABLE IF EXISTS {$table}");
            $worker->close();
        }
    }

    public function test_poll_stops_at_its_claim_budget(): void
    {
        global $wpdb;

        $table = Schema::table(Schema::TABLE_SHIP_ACTIONS);
        $limit = 4 * ActionProcessor::BATCH_SIZE;
        for ($i = 0; $i <= $limit; $i++) {
            $wpdb->insert($table, ['ship_post_id' => 100000 + $i, 'action_type' => 'unreadable']);
        }

        $command = helm(ActionCommand::class);
        $command->run();
        $this->assertCount($limit, $this->actions->blockedIds());
        $command->run();
        $this->assertCount($limit + 1, $this->actions->blockedIds());
    }

    public function test_failed_claim_write_aborts_the_poll_and_leaves_all_work_due(): void
    {
        $first = $this->insert();
        $second = $this->insert();
        try {
            $this->withFailedUpdate('SET status =', fn () => helm(ActionProcessor::class)->run());
            $this->fail('Expected a failed queue claim.');
        } catch (LockUnavailableException $error) {
            $this->assertSame(1205, $error->getCode());
        }

        $claims = $this->actions->claimReady(2);
        $this->assertSame([$first->id, $second->id], array_column($claims->actions, 'id'));
        $this->assertSame(0, $this->actions->claimReady(2)->count());
    }

    public function test_expired_worker_cannot_fail_a_reclaimed_checkpoint(): void
    {
        $action = $this->insert(['attempts' => 3]);
        $states = helm(ShipStateRepository::class);
        $states->updateCurrentAction($this->shipId, $action->id);
        $old = $this->actions->claimReady(1)->actions[0];
        Date::advanceTestNow(Action::LEASE_SECONDS + 1);
        $owner = $this->actions->claimReady(1)->actions[0];

        try {
            helm(ActionResolver::class)->failAfterRetries($old);
            $this->fail('Only the current owner can fail an action.');
        } catch (ClaimLostException) {
            $saved = $this->actions->find($action->id);
            $this->assertSame(ActionStatus::Running, $saved->status);
            $this->assertEquals($owner->processing_at, $saved->processing_at);
            $this->assertSame($action->id, $states->find($this->shipId)->current_action_id);
        }
    }

    public function test_interrupted_cleanup_cannot_restart_an_exhausted_action(): void
    {
        $action = $this->insert(['attempts' => 3, 'type' => ActionType::ScanPlanet]);
        $states = helm(ShipStateRepository::class);
        $states->updateCurrentAction($this->shipId, $action->id);
        $claim = $this->actions->claimReady(1)->actions[0];

        $table = Schema::table(Schema::TABLE_SHIP_STATE);
        $interrupt = static function (string $sql) use ($table): string {
            if (str_contains($sql, "FROM {$table} ") && str_contains($sql, 'FOR UPDATE')) {
                throw new RuntimeException('Interrupted cleanup');
            }
            return $sql;
        };
        add_filter('query', $interrupt);
        try {
            helm(ActionResolver::class)->failAfterRetries($claim);
        } catch (RuntimeException $error) {
            $this->assertSame('Interrupted cleanup', $error->getMessage());
        } finally {
            remove_filter('query', $interrupt);
        }

        $pending = $this->actions->find($action->id);
        $this->assertSame(Action::MAX_ATTEMPTS, $pending->attempts);
        $this->assertTrue($pending->isProcessing());
        $this->assertFalse($pending->isBlocked());
        $this->assertSame($action->id, $states->find($this->shipId)->current_action_id);

        Date::advanceTestNow(Action::LEASE_SECONDS + 1);
        $this->assertSame(1, helm(ActionProcessor::class)->processReady()->failed);
        $failed = $this->actions->find($action->id);
        $this->assertSame(ActionStatus::Failed, $failed->status);
        $this->assertSame('Something went wrong. Your ship stopped this action.', $failed->result['error']['message']);
        $this->assertNull($states->find($this->shipId)->current_action_id);
    }

    public function test_failure_cleanup_preserves_another_actions_slot(): void
    {
        $old = $this->insert(['attempts' => 3]);
        $current = $this->insert(['deferred_until' => Date::addSeconds(Date::now(), 60)]);
        $states = helm(ShipStateRepository::class);
        $states->updateCurrentAction($this->shipId, $current->id);

        helm(ActionProcessor::class)->run();

        $this->assertSame(ActionStatus::Failed, $this->actions->find($old->id)->status);
        $this->assertSame($current->id, $states->find($this->shipId)->current_action_id);
        $this->assertSame(ActionStatus::Pending, $this->actions->find($current->id)->status);
    }

    public function test_resume_distinguishes_a_database_failure_from_an_ineligible_action(): void
    {
        $action = $this->insert(['attempts' => Action::MAX_ATTEMPTS]);
        try {
            $this->withFailedUpdate('SET attempts =', fn () => $this->actions->resume($action->id));
            $this->fail('Expected a database failure.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('Unable to resume', $error->getMessage());
        }

        $this->assertTrue($this->actions->resume($action->id));
        $this->assertFalse($this->actions->resume($action->id));
    }

    private function withFailedUpdate(string $operation, callable $callback): void
    {
        global $wpdb;

        $table = Schema::table(Schema::TABLE_SHIP_ACTIONS);
        $fail = static fn (string $sql): string => str_contains($sql, "UPDATE `{$table}` {$operation}")
            ? "SIGNAL SQLSTATE 'HY000' SET MYSQL_ERRNO = 1205, MESSAGE_TEXT = 'Injected failure'"
            : $sql;
        $previous = $wpdb->suppress_errors(true);
        add_filter('query', $fail);
        try {
            $callback();
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($previous);
        }
    }
}
