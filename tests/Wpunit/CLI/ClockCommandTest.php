<?php

declare(strict_types=1);

namespace Tests\Wpunit\CLI;

use Helm\CLI\ClockCommand;
use Helm\Lib\Clock;
use Helm\Lib\Date;
use Helm\Lib\GameClock;
use Helm\Origin\Origin;
use Psr\Log\NullLogger;
use Tests\Support\TestCase;
use WP_CLI;
use WP_CLI\Loggers\Execution;

final class ClockCommandTest extends TestCase
{
    public function test_status_reports_both_times_in_a_new_process(): void
    {
        $previous = WP_CLI::get_logger();
        $output = new Execution();
        WP_CLI::set_logger($output);
        try {
            Date::setTestNow('2030-01-01 00:00:00');
            $clock = new GameClock(new Clock(), new Origin(), new NullLogger());
            $clock->changeSpeed(60);
            Date::advanceTestNow(5);
            $reader = new GameClock(new Clock(), new Origin(), new NullLogger());
            (new ClockCommand($reader))->status();
        } finally {
            Date::setTestNow();
            WP_CLI::set_logger($previous);
        }

        $this->assertStringContainsString('2030-01-01T00:00:05', $output->stdout);
        $this->assertStringContainsString('2030-01-01T00:05:00', $output->stdout);
        $this->assertStringContainsString('60x', $output->stdout);
    }
}
