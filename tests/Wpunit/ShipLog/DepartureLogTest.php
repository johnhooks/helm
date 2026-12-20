<?php

declare(strict_types=1);

namespace Tests\Wpunit\ShipLog;

use Helm\Celestials\CelestialService;
use Helm\Database\Contracts\Transactions;
use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\Navigation\Contracts\EdgeRepository;
use Helm\Navigation\Contracts\UserEdgeRepository;
use Helm\ShipLink\ActionResolver;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Resources\ActionResource;
use Helm\ShipLog\CaptainVoice;
use Helm\ShipLog\Contracts\Narrator;
use Helm\ShipLog\Contracts\VisitRepository;
use Helm\ShipLog\DepartureLog;
use Helm\ShipLog\ProceduralNarrator;
use Helm\ShipLog\Publisher;
use Helm\ShipLog\SystemHistory;
use Helm\ShipLog\VisitFacts;
use Helm\ShipLog\VisitHistory;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\Support\WpunitTester;

/** @property WpunitTester $tester */
final class DepartureLogTest extends WPTestCase
{
    private ActionRepository $actions;
    private int $ship;
    private int $star;
    private int $origin;
    private int $target;
    private int $edge;

    public function set_up(): void
    {
        parent::set_up();
        $this->tester->haveOrigin();
        $this->actions = helm(ActionRepository::class);
        $star = $this->tester->haveStar(['id' => 'HOME', 'distanceLy' => 0]);
        $this->star = $star->postId();
        $this->origin = $this->tester->getNodeForStar($star)->id;
        $this->target = $this->tester->getNodeForStar($this->tester->haveStar(['id' => 'SECRET', 'distanceLy' => 4]))->id;
        $this->edge = helm(EdgeRepository::class)->create($this->origin, $this->target, 4)->id;
        helm(UserEdgeRepository::class)->upsert(1, $this->edge);
        $this->ship = $this->tester->haveShip(['name' => 'Peregrine', 'node_id' => $this->origin, 'core_life' => 1000])->postId();
    }

    public function test_departure_schedules_one_anonymous_entry_on_the_star_left(): void
    {
        $this->scan($this->target, 'resource_exhausted');
        $this->scan($this->target + 100, 'resource_exhausted');
        $this->scan($this->target, null, true);
        $this->scan($this->target + 200, null, true);
        $jump = Date::withTestNow('2032-08-14 10:47:00', fn () => $this->depart());
        $due = Date::fromString('2032-08-14 12:00:00')->getTimestamp();
        $this->assertSame($due, as_next_scheduled_action(DepartureLog::HOOK, [$jump->id], 'helm'));
        $this->assertArrayNotHasKey('runtime_state', (new ActionResource($jump, helm(GameClock::class)->sample()))->toArray());

        Date::withTestNow('2032-08-14 11:59:59', fn () => do_action(DepartureLog::HOOK, $jump->id));
        $this->assertSame([], get_comments(['post_id' => $this->star]));
        $narrator = new class implements Narrator {
            public VisitFacts $story;
            public function narrate(VisitFacts $story, SystemHistory $history = new SystemHistory()): string
            {
                $this->story = $story;
                return 'A new passage. <b>Finally.</b>';
            }
        };
        Date::withTestNow('2032-08-14 12:00:00', function () use ($jump, $narrator): void {
            $this->publisher($narrator)->publish($jump->id);
            do_action(DepartureLog::HOOK, $jump->id);
        });
        $this->assertSame(2, $narrator->story->attempts);
        $this->assertSame(1, $narrator->story->powerStops);
        $this->assertSame(['attempts', 'powerStops', 'missedSweeps', 'waypoints', 'voice', 'variation', 'firstVisit', 'firstArrival', 'discoveries', 'salvage', 'passages', 'emptySurveys', 'failedRecoveries', 'miningRetry'], array_keys(get_object_vars($narrator->story)));
        $comments = get_comments(['post_id' => $this->star, 'status' => 'approve', 'type' => 'comment']);
        $this->assertCount(1, $comments);
        $this->assertSame('Peregrine', $comments[0]->comment_author);
        $this->assertSame('A new passage. Finally.', $comments[0]->comment_content);
        $this->assertSame(0, (int) $comments[0]->user_id);
        $this->assertSame('', $comments[0]->comment_author_email);
    }

    public function test_accelerated_departure_keeps_the_real_publication_delay(): void
    {
        $this->scan($this->target, null, true);
        Date::withTestNow('2032-08-14 10:47:00', function (): void {
            $clock = helm(GameClock::class);
            $start = Date::now();
            $clock->changeSpeed(60);
            try {
                Date::advanceTestNow(120);
                $jump = $this->depart();
                $due = Date::fromString('2032-08-14 12:00:00')->getTimestamp();
                $this->assertSame($due, as_next_scheduled_action(DepartureLog::HOOK, [$jump->id], 'helm'));

                // Game time already passed noon, but it is only 10:49 UTC.
                do_action(DepartureLog::HOOK, $jump->id);
                $this->assertSame([], get_comments(['post_id' => $this->star]));
            } finally {
                Date::setTestNow($start);
                $clock->changeSpeed(1);
            }
        });
    }

    public function test_two_ships_in_the_same_hour_each_get_a_log(): void
    {
        Date::withTestNow('2032-08-14 10:00:00', function (): void {
            $due = Date::fromString('2032-08-14 11:00:00')->getTimestamp();
            foreach (['First', 'Second'] as $name) {
                $this->ship = $this->tester->haveShip(['name' => $name, 'node_id' => $this->origin])->postId();
                $this->scan($this->target, null, true);
                $jump = $this->depart();
                $this->assertSame($due, as_next_scheduled_action(DepartureLog::HOOK, [$jump->id], 'helm'));
                Date::withTestNow('2032-08-14 11:00:00', fn () => do_action(DepartureLog::HOOK, $jump->id));
            }
        });
        $comments = get_comments(['post_id' => $this->star, 'status' => 'approve']);
        $this->assertEqualsCanonicalizing(['First', 'Second'], array_column($comments, 'comment_author'));
        foreach ($comments as $comment) {
            $this->assertNotSame('', $comment->comment_content);
            $this->assertStringNotContainsString('SECRET', $comment->comment_content);
        }
    }

    public function test_rolled_back_jump_leaves_no_scheduled_publication(): void
    {
        $this->scan($this->target, null, true);
        $transactions = helm(Transactions::class);
        $transactions->begin();
        try {
            $jump = $this->depart();
            $this->assertNotFalse(as_next_scheduled_action(DepartureLog::HOOK, [$jump->id], 'helm'));
        } finally {
            $transactions->rollback();
        }
        $this->assertFalse(as_next_scheduled_action(DepartureLog::HOOK, [$jump->id], 'helm'));
    }

    public function test_schedule_failure_leaves_the_jump_and_story_intact(): void
    {
        $this->scan($this->target, null, true);
        add_filter('pre_as_schedule_single_action', '__return_zero');
        try {
            $jump = $this->depart();
        } finally {
            remove_filter('pre_as_schedule_single_action', '__return_zero');
        }
        $this->assertSame(ActionStatus::Fulfilled, $jump->status);
        $this->assertSame($this->target, $jump->result['current_node_id']);
        $this->assertArrayHasKey('departure', $jump->runtime_state);
        $this->assertFalse(as_next_scheduled_action(DepartureLog::HOOK, [$jump->id], 'helm'));
    }

    public function test_protected_star_does_not_publish(): void
    {
        $this->scan($this->target, null, true);
        $jump = $this->depart();
        wp_update_post(['ID' => $this->star, 'post_password' => 'private']);
        Date::withTestNow(Date::addSeconds(Date::now(), 7200), fn () => do_action(DepartureLog::HOOK, $jump->id));
        $this->assertSame([], get_comments(['post_id' => $this->star]));
    }

    public function test_known_routes_and_incomplete_scans_stay_quiet(): void
    {
        $this->scan($this->target, null, false);
        $this->scan($this->target + 1, 'resource_exhausted', true, viaWaypoint: true);
        $jump = $this->depart();
        $this->assertArrayNotHasKey('departure', $jump->runtime_state ?? []);
        $this->assertFalse(as_next_scheduled_action(DepartureLog::HOOK, [$jump->id], 'helm'));
    }

    public function test_only_an_actual_transfer_ends_a_visit_even_across_history_pages(): void
    {
        $this->scan($this->target, null, true);
        $failed = new Action(['ship_post_id' => $this->ship, 'type' => ActionType::Jump, 'status' => ActionStatus::Failed]);
        $this->assertTrue($this->actions->insert($failed));
        for ($i = 0; $i < 21; $i++) {
            $this->scan($this->target + 1, 'resource_exhausted');
        }
        $history = helm(VisitHistory::class);
        $this->assertSame(1, $history->facts($history->visit($this->ship, PHP_INT_MAX), $this->origin, 1, 99)->attempts);
        $failed->result = ['phases' => [['completed_at' => Date::nowString()]]];
        $this->assertTrue($this->actions->update($failed));
        $this->assertNull($history->facts($history->visit($this->ship, PHP_INT_MAX), $this->origin, 1, 99));
    }

    public function test_new_waypoint_on_an_earlier_attempt_counts_and_unavailable_narrator_falls_back(): void
    {
        $this->scan($this->target, 'resource_exhausted', true, viaWaypoint: true);
        $this->scan($this->target, null, false, viaWaypoint: true);
        $jump = $this->depart();
        $this->assertSame(1, $jump->runtime_state['departure']['visit']['facts']['waypoints']);
        $publisher = $this->publisher(new class implements Narrator {
            public function narrate(VisitFacts $story, SystemHistory $history = new SystemHistory()): string
            {
                throw new RuntimeException('Unavailable');
            }
        });
        Date::withTestNow(Date::addSeconds(Date::now(), 7200), fn () => $publisher->publish($jump->id));
        $comments = get_comments(['post_id' => $this->star]);
        $this->assertCount(1, $comments);
        $expected = (new ProceduralNarrator())->narrate(new VisitFacts(...$jump->runtime_state['departure']['visit']['facts']));
        $this->assertSame($expected, $comments[0]->comment_content);
    }

    public function test_first_arrival_is_recorded_on_transfer_even_if_another_pilot_leaves_first(): void
    {
        $jump = $this->depart();
        $arrival = $jump->runtime_state['arrival'];
        $this->assertTrue($arrival['firstArrival']);
        $this->assertTrue($arrival['firstVisit']);
        $this->assertArrayNotHasKey('departure', $jump->runtime_state);
        $visits = helm(VisitRepository::class);
        $star = helm(CelestialService::class)->getStarAtNode($this->target)->postId();
        $this->assertSame(['firstArrival' => false, 'firstVisit' => true], $visits->arrive($star, 2, 222));
        $this->assertSame(['firstArrival' => false, 'firstVisit' => false], $visits->arrive($star, 1, 223));

        [$this->origin, $this->target] = [$this->target, $this->origin];
        $back = $this->depart();
        Date::withTestNow(Date::addSeconds(Date::now(), 7200), fn () => do_action(DepartureLog::HOOK, $back->id));
        $visit = $visits->find($back->id);
        $this->assertNotNull($visit);
        $this->assertSame($jump->id, $visit->actions[0]);
        $this->assertSame($this->target, $visit->from);
        $this->assertSame($this->target, $visit->to);
        $this->assertSame($arrival['at'], $visit->arrivedAt);
        $this->assertSame('First recorded arrival', $visit->facts->details());
    }

    public function test_actual_discoveries_and_recovery_share_one_entry_with_private_snapshots(): void
    {
        $actions = [
            [ActionType::Survey, ['completed_cycles' => 1]],
            [ActionType::Survey, ['discoveries' => [['kind' => 'deposit', 'key' => 'SECRET']]]],
            [ActionType::Salvage, ['stop_reason' => 'cargo_full']],
            [ActionType::Salvage, ['items' => [['label' => 'SECRET']]]],
        ];
        foreach ($actions as [$type, $result]) {
            $this->assertTrue($this->actions->insert(new Action([
                'ship_post_id' => $this->ship,
                'type' => $type,
                'status' => ActionStatus::Partial,
                'params' => ['node_id' => $this->origin, 'discovery_key' => 'SECRET'],
                'result' => $result,
            ])));
        }
        wp_set_current_user(1);
        $post = $_POST;
        try {
            $_POST['helm_captain_nonce'] = wp_create_nonce('helm_captain');
            $_POST['helm_captain'] = 'grump';
            CaptainVoice::save(1);
            $jump = $this->depart();
            $_POST['helm_captain'] = 'hero';
            CaptainVoice::save(1);
        } finally {
            $_POST = $post;
        }
        $this->assertSame(CaptainVoice::Hero, CaptainVoice::forPilot(1));
        Date::withTestNow(Date::addSeconds(Date::now(), 7200), fn () => do_action(DepartureLog::HOOK, $jump->id));
        $visits = helm(VisitRepository::class);
        $visit = $visits->find($jump->id);
        $this->assertSame('grump', $visit->facts->voice);
        $this->assertCount(5, $visit->actions);
        $this->assertSame(1, $visit->facts->emptySurveys);
        $this->assertSame(1, $visit->facts->failedRecoveries);
        $this->assertSame(1, $visit->pilotId);
        $comments = get_comments(['post_id' => $this->star]);
        $this->assertCount(1, $comments);
        $comment = $comments[0];
        $this->assertSame('1 discovery · Salvage recovered', apply_filters('helm_visit_details', '', (int) $comment->comment_ID));
        $this->assertStringNotContainsString('SECRET', get_comment_text($comment));
        $this->assertStringNotContainsString('SECRET', apply_filters('comment_text_rss', $comment->comment_content));
        $this->assertSame([$comment->comment_content], $visits->history($visit, $this->star)->recent);
        wp_set_comment_status($comment->comment_ID, 'spam');
        Date::withTestNow(Date::addSeconds(Date::now(), 7200), fn () => do_action(DepartureLog::HOOK, $jump->id));
        $this->assertSame([], get_comments(['post_id' => $this->star, 'status' => 'approve']));
    }

    public function test_only_public_system_reports_contribute_to_a_return(): void
    {
        $this->scan($this->target, null, true);
        $jump = $this->depart();
        $elsewhere = helm(CelestialService::class)->getStarAtNode($this->target)->postId();
        $at = Date::now()->getTimestamp();
        $add = static function (int $star, int $ship, string $name, int $days, int $approved = 1) use ($at): void {
            $date = gmdate('Y-m-d H:i:s', $at - $days * DAY_IN_SECONDS);
            $id = wp_insert_comment([
                'comment_post_ID' => $star,
                'comment_author' => $name,
                'comment_content' => "Report from {$name}",
                'comment_date_gmt' => $date,
                'comment_date' => $date,
                'comment_approved' => $approved,
            ]);
            if ($ship !== 0) {
                add_comment_meta($id, '_helm_ship', $ship);
            }
        };
        $add($this->star, $this->ship, 'Peregrine', 41);
        $add($this->star, 501, 'Aurora', 11);
        $add($this->star, 502, 'Finch', 10);
        $add($this->star, 501, 'Aurora', 9);
        $add($this->star, 503, 'Unapproved', 8, 0);
        $add($this->star, 0, 'Reader', 7);
        $add($elsewhere, 504, 'Elsewhere', 6);
        $add($this->star, 505, 'Future', -5);

        Date::withTestNow(Date::addSeconds(Date::now(), 7200), fn () => do_action(DepartureLog::HOOK, $jump->id));
        $comments = get_comments(['post_id' => $this->star, 'meta_key' => '_helm_departure_action']);
        $this->assertCount(1, $comments);
        $this->assertStringContainsString('2 other names', $comments[0]->comment_content);
        $this->assertStringNotContainsString('Unapproved', $comments[0]->comment_content);
    }

    public function test_a_busy_star_can_age_out_the_comparison_but_keep_the_ships_own_wording(): void
    {
        $this->scan($this->target, null, true);
        $jump = $this->depart();
        $visits = helm(VisitRepository::class);
        Date::withTestNow(Date::addSeconds(Date::now(), 7200), fn () => do_action(DepartureLog::HOOK, $jump->id));
        $visit = $visits->find($jump->id);
        $comment = get_comments(['post_id' => $this->star])[0];
        Date::withTestNow(Date::addSeconds(Date::now(), 40 * DAY_IN_SECONDS), function () use ($visits, $visit, $comment): void {
            $this->assertSame(1, $visits->history($visit, $this->star)->previousPassages);
            for ($i = 0; $i < SystemHistory::LIMIT; $i++) {
                $id = wp_insert_comment([
                    'comment_post_ID' => $this->star,
                    'comment_author' => "Ship {$i}",
                    'comment_content' => "Report {$i}",
                    'comment_date_gmt' => Date::nowString(),
                    'comment_approved' => 1,
                ]);
                add_comment_meta($id, '_helm_ship', $this->ship + $i + 1);
            }
            $history = $visits->history($visit, $this->star);
            $this->assertSame(0, $history->previousPassages);
            $this->assertContains($comment->comment_content, $history->recent);
            wp_set_comment_status($comment->comment_ID, 'hold');
            $this->assertNotContains($comment->comment_content, $visits->history($visit, $this->star)->recent);
        });
    }

    public function test_feed_links_resolve_only_the_requested_star_with_and_without_pretty_permalinks(): void
    {
        $this->scan($this->target, null, true);
        $jump = $this->depart();
        Date::withTestNow(Date::addSeconds(Date::now(), 7200), fn () => do_action(DepartureLog::HOOK, $jump->id));
        wp_set_current_user(0);
        foreach (['', '/%postname%/'] as $structure) {
            update_option('permalink_structure', $structure);
            $this->go_to(get_post_comments_feed_link($this->star));
            $this->assertTrue(is_comment_feed());
            $this->assertTrue(is_singular('helm_star'));
            $this->assertSame($this->star, get_queried_object_id());
            $this->assertSame('Peregrine', $GLOBALS['wp_query']->comments[0]->comment_author);
        }
    }

    public function test_meta_failure_rolls_back_the_comment_and_a_retry_can_publish(): void
    {
        $this->scan($this->target, null, true);
        $jump = $this->depart();
        $deny = static fn ($value, $id, $key) => $key === '_helm_visit' ? false : $value;
        Date::withTestNow(Date::addSeconds(Date::now(), 7200), function () use ($deny, $jump): void {
            add_filter('add_comment_metadata', $deny, 10, 3);
            try {
                do_action(DepartureLog::HOOK, $jump->id);
                $this->fail('Expected failed comment metadata to abort publication.');
            } catch (RuntimeException $error) {
                $this->assertStringContainsString('Could not save the departure log', $error->getMessage());
            } finally {
                remove_filter('add_comment_metadata', $deny);
            }
            $this->assertSame([], get_comments(['post_id' => $this->star, 'cache_results' => false]));
            do_action(DepartureLog::HOOK, $jump->id);
            $this->assertCount(1, get_comments(['post_id' => $this->star, 'cache_results' => false]));
        });
    }

    public function test_permanent_removal_survives_a_late_delivery(): void
    {
        $this->scan($this->target, null, true);
        $jump = $this->depart();
        Date::withTestNow(Date::addSeconds(Date::now(), 7200), function () use ($jump): void {
            do_action(DepartureLog::HOOK, $jump->id);
            $comment = get_comments(['post_id' => $this->star])[0];
            $this->assertTrue(wp_delete_comment($comment, true));
            do_action(DepartureLog::HOOK, $jump->id);
            $this->assertSame([], get_comments(['post_id' => $this->star]));
        });
    }

    public function test_comment_filters_cannot_hide_a_delivery_from_a_retry(): void
    {
        $this->scan($this->target, null, true);
        $jump = $this->depart();
        Date::withTestNow(Date::addSeconds(Date::now(), 7200), function () use ($jump): void {
            do_action(DepartureLog::HOOK, $jump->id);
            add_filter('comments_pre_query', '__return_empty_array');
            try {
                do_action(DepartureLog::HOOK, $jump->id);
            } finally {
                remove_filter('comments_pre_query', '__return_empty_array');
            }
            $this->assertCount(1, get_comments(['post_id' => $this->star, 'cache_results' => false]));
        });
    }

    public function test_failed_delivery_lookup_aborts_before_writing_a_comment(): void
    {
        global $wpdb;
        $this->scan($this->target, null, true);
        $jump = $this->depart();
        foreach (['_helm_departure_action', '_helm_removed_departure_'] as $key) {
            $fail = static fn (string $sql): string => str_starts_with($sql, 'SELECT') && str_contains($sql, $key)
                ? "SIGNAL SQLSTATE 'HY000' SET MESSAGE_TEXT = 'Injected delivery failure'"
                : $sql;
            $previous = $wpdb->suppress_errors(true);
            add_filter('query', $fail);
            $failure = null;
            try {
                Date::withTestNow(Date::addSeconds(Date::now(), 7200), fn () => do_action(DepartureLog::HOOK, $jump->id));
            } catch (RuntimeException $error) {
                $failure = $error;
            } finally {
                remove_filter('query', $fail);
                $wpdb->suppress_errors($previous);
            }
            $this->assertNotNull($failure);
            $this->assertStringContainsString("departure {$jump->id}", $failure->getMessage());
            $this->assertSame([], get_comments(['post_id' => $this->star, 'cache_results' => false]));
        }
    }

    public function test_only_recovery_at_the_same_deposit_counts_as_hard_won_mining(): void
    {
        $history = helm(VisitHistory::class);
        $mine = fn (string $key, int $count): Action => new Action([
            'ship_post_id' => $this->ship,
            'type' => ActionType::Mine,
            'status' => ActionStatus::Partial,
            'params' => ['node_id' => $this->origin, 'discovery_key' => $key],
            'result' => ['stop_reason' => 'cargo_full', 'quantity' => $count],
        ]);
        $actions = [$mine('a', 0), $mine('b', 2)];
        $this->assertNull($history->facts($actions, $this->origin, 1, 100));
        $actions[] = $mine('a', 1);
        $facts = $history->facts($actions, $this->origin, 1, 100);
        $this->assertTrue($facts->miningRetry);
        $this->assertNotSame('', (new ProceduralNarrator())->narrate($facts));
    }

    public function test_subscriber_can_preview_and_only_set_their_own_voice(): void
    {
        $id = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($id);
        $this->assertSame(CaptainVoice::Neutral, CaptainVoice::forPilot($id));
        ob_start();
        CaptainVoice::profile(get_userdata($id));
        $html = ob_get_clean();
        $this->assertSame(4, substr_count($html, 'name="helm_captain"'));
        $this->assertSame(4, substr_count(strtolower($html), 'power'));
        $post = $_POST;
        try {
            $_POST['helm_captain'] = 'hero';
            $_POST['helm_captain_nonce'] = 'bad';
            CaptainVoice::save($id);
            $this->assertSame(CaptainVoice::Neutral, CaptainVoice::forPilot($id));
            $_POST['helm_captain_nonce'] = wp_create_nonce('helm_captain');
            CaptainVoice::save(1);
            $this->assertSame(CaptainVoice::Neutral, CaptainVoice::forPilot(1));
            CaptainVoice::save($id);
            $this->assertSame(CaptainVoice::Hero, CaptainVoice::forPilot($id));
            $_POST['helm_captain'] = 'unknown';
            CaptainVoice::save($id);
            $this->assertSame(CaptainVoice::Hero, CaptainVoice::forPilot($id));
        } finally {
            $_POST = $post;
        }
    }

    private function publisher(Narrator $narrator): Publisher
    {
        return new Publisher($this->actions, helm(CelestialService::class), helm(Transactions::class), helm(VisitRepository::class), $narrator, new NullLogger());
    }

    private function scan(int $target, ?string $stop, bool $new = false, bool $viaWaypoint = false): void
    {
        $discoveries = [];
        if ($viaWaypoint) {
            $discoveries[] = ['discovered_node_id' => 1000, 'discovered_edge_id' => 1];
        }
        if ($stop === null) {
            $discoveries[] = ['discovered_node_id' => $target, 'discovered_edge_id' => 2];
        }
        $action = new Action([
            'ship_post_id' => $this->ship,
            'type' => ActionType::ScanRoute,
            'status' => $stop === null ? ActionStatus::Fulfilled : ActionStatus::Failed,
            'params' => ['source_node_id' => $this->origin, 'target_node_id' => $target],
            'runtime_state' => ['newConnection' => $new],
            'result' => [
                'stop_reason' => $stop,
                'discoveries' => $discoveries,
            ],
        ]);
        $this->assertTrue($this->actions->insert($action));
    }

    private function depart(): Action
    {
        $jump = new Action([
            'ship_post_id' => $this->ship,
            'type' => ActionType::Jump,
            'params' => ['from_node_id' => $this->origin, 'target_node_id' => $this->target, 'route' => [$this->edge]],
            'deferred_until' => helm(GameClock::class)->now(),
        ]);
        $this->assertTrue($this->actions->insert($jump));
        return helm(ActionResolver::class)->resolve($jump->id);
    }
}
