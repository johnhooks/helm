<?php

declare(strict_types=1);

namespace Tests\Wpunit\Origin;

use Helm\Core\ErrorCode;
use Helm\Exceptions\HelmException;
use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\Lib\Clock;
use Helm\Origin\Origin;
use Helm\Simulation\Environment;
use InvalidArgumentException;
use lucatume\WPBrowser\TestCase\WPTestCase;
use Psr\Log\NullLogger;

final class GameClockTest extends WPTestCase
{
    public function test_reanchoring_retains_elapsed_game_time_across_worker_runs(): void
    {
        $start = Date::fromString('2026-01-01 12:00:00.400000');
        $first = $this->clock();
        $this->assertSame($start, $first->at($start));
        $fast = Date::withTestNow($start, fn () => $first->changeSpeed(60));
        $this->assertEquals($start, $first->at($start));
        $this->assertSame($fast, $first->state());
        $this->assertSame('12:00:15.400000', $first->at($start->modify('+250 milliseconds'))->format('H:i:s.u'));

        $next = $this->clock();
        $later = Date::addSeconds($start, 60);
        $this->assertEquals($fast, $next->state());
        $normal = Date::withTestNow($later, fn () => $next->changeSpeed(1));
        $this->assertEquals($first->at($later), $next->at($later));
        $this->assertSame('13:00:10.400000', $next->at(Date::addSeconds($later, 10))->format('H:i:s.u'));
        $this->assertEquals($normal, $this->clock()->state());
    }

    public function test_invalid_speed_leaves_the_saved_clock_alone(): void
    {
        $service = $this->clock();
        $clock = $service->changeSpeed(60);
        try {
            $service->changeSpeed(0);
            $this->fail('Zero speed accepted');
        } catch (InvalidArgumentException $error) {
            $this->assertEquals($clock, $this->clock()->state());
        }
    }

    public function test_fixed_simulation_time_is_independent_of_the_origin(): void
    {
        $live = $this->clock();
        $simulation = Environment::create('clock')->get(GameClock::class);
        Date::withTestNow('2030-01-01', function () use ($live, $simulation): void {
            $live->changeSpeed(60);
            $start = $simulation->now();
            Date::advanceTestNow(5);
            $this->assertEquals(Date::addSeconds($start, 5), $simulation->now());
            $this->assertEquals(Date::addSeconds($start, 300), $live->now());
        });
    }

    private function clock(): GameClock
    {
        return new GameClock(new Clock(), new Origin(), new NullLogger());
    }

    public function test_failed_read_is_distinct_from_an_unconfigured_clock(): void
    {
        global $wpdb;
        $service = $this->clock();
        $fail = static fn (string $sql) => str_contains($sql, 'helm_game_clock') ? 'SELECT missing_clock_column' : $sql;
        $previous = $wpdb->suppress_errors();
        add_filter('query', $fail);
        try {
            $service->state();
            $this->fail('Failed clock read silently used real time');
        } catch (HelmException $error) {
            $this->assertSame(ErrorCode::ClockUnavailable, $error->errorCode);
            $this->assertSame(503, $error->toRestError()->get_error_data()['status']);
            $this->assertStringNotContainsString('missing_clock_column', $error->getMessage());
        } finally {
            remove_filter('query', $fail);
            $wpdb->suppress_errors($previous);
        }
        $this->assertSame(1, $service->state()->speed);
    }
}
