<?php

declare(strict_types=1);

namespace Helm\ShipLog;

/** The public projection. No identities, dates, targets, cargo or ship readings. */
final readonly class VisitFacts
{
    public function __construct(
        public int $attempts = 0,
        public int $powerStops = 0,
        public int $missedSweeps = 0,
        public int $waypoints = 0,
        public string $voice = 'neutral',
        public int $variation = 0,
        public bool $firstVisit = false,
        public bool $firstArrival = false,
        public int $discoveries = 0,
        public int $salvage = 0,
        public int $passages = 0,
        public int $emptySurveys = 0,
        public int $failedRecoveries = 0,
        public bool $miningRetry = false,
    ) {
    }

    public function details(): string
    {
        $details = [];
        if ($this->firstArrival) {
            $details[] = __('First recorded arrival', 'helm');
        } elseif ($this->firstVisit) {
            $details[] = __('Pilot’s first visit', 'helm');
        }
        if ($this->passages > 0) {
            /* translators: %d: number of new passages. */
            $details[] = sprintf(_n('%d new passage', '%d new passages', $this->passages, 'helm'), $this->passages);
        }
        if ($this->discoveries > 0) {
            /* translators: %d: number of discoveries. */
            $details[] = sprintf(_n('%d discovery', '%d discoveries', $this->discoveries, 'helm'), $this->discoveries);
        }
        if ($this->salvage > 0) {
            $details[] = __('Salvage recovered', 'helm');
        }
        if ($this->miningRetry) {
            $details[] = __('Mining retry succeeded', 'helm');
        }
        return implode(' · ', $details);
    }
}
