<?php

declare(strict_types=1);

namespace Helm\Origin;

use InvalidArgumentException;

/** The two anchors refer to the same instant, in Unix microseconds. */
final readonly class ClockState
{
    public function __construct(
        public int $realAnchor = 0,
        public int $gameAnchor = 0,
        public int $speed = 1,
    ) {
        if ($speed < 1) {
            throw new InvalidArgumentException('Clock speed must be a positive integer.');
        }
    }
}
