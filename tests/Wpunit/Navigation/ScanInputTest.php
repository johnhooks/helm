<?php

declare(strict_types=1);

namespace Tests\Wpunit\Navigation;

use Helm\Navigation\Node;
use Helm\Navigation\ScanInput;
use lucatume\WPBrowser\TestCase\WPTestCase;

final class ScanInputTest extends WPTestCase
{
    public function test_scan_stats_are_bounded_without_rounding_valid_values(): void
    {
        $from = new Node(1, 0, 0, 0);
        $to = new Node(2, 3, 4, 0);
        $input = ScanInput::withStats($from, $to, -0.1, 0.584, 1.2);

        self::assertSame(0.0, $input->chance);
        self::assertSame(0.584, $input->skill);
        self::assertSame(1.0, $input->efficiency);
        self::assertSame(5.0, $input->distance());
    }
}
