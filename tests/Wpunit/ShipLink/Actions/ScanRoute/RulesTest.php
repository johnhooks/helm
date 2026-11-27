<?php

declare(strict_types=1);

namespace Tests\Wpunit\ShipLink\Actions\ScanRoute;

use Helm\Lib\Date;
use Helm\ShipLink\Actions\ScanRoute\Rules;
use Helm\ShipLink\Actions\ScanRoute\RuntimeState;
use lucatume\WPBrowser\TestCase\WPTestCase;

class RulesTest extends WPTestCase
{
    public function test_retained_work_strengthens_later_crests_and_retuning_drops_opportunity(): void
    {
        $state = new RuntimeState(requiredWork: 100, sweepStartedAt: 10000);
        $crest = Rules::chanceAt($state, 30, 13600);
        $state->work = 30 * Rules::RETENTION;
        $state->sweepStartedAt = 13600;
        $this->assertLessThan($crest, Rules::chanceAt($state, $state->work + 2.5, 13900));
        $this->assertGreaterThan($crest, Rules::chanceAt($state, $state->work + 30, 17200));
    }

    public function test_floor_remains_positive_and_chance_is_scaled_to_interval(): void
    {
        $state = new RuntimeState(requiredWork: 100, sweepStartedAt: 10000);
        $this->assertEqualsWithDelta(1 - sqrt(0.999), Rules::chanceAt($state, 0, 10300), 1e-12);
        $this->assertEqualsWithDelta(1 - sqrt(0.4), Rules::chanceAt($state, 100, 13600), 1e-12);
        $this->assertSame(Rules::chanceAt($state, 100, 13600), Rules::chanceAt($state, 1000, 13600));
    }
}
