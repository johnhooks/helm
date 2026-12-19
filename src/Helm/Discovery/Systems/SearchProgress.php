<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems;

/** Pilot study in one search category. Thresholds stay on the server. */
final readonly class SearchProgress
{
    public function __construct(
        public float $work = 0.0,
        public int $finds = 0,
        public float $nextWork = 0.0,
    ) {
    }
}
