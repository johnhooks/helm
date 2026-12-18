<?php

declare(strict_types=1);

namespace Tests\Support\ShipLog;

use Helm\ShipLog\VisitFacts;

final class OriginalNarrator
{
    public function narrate(VisitFacts $story): string
    {
        return match ($story->voice) {
            'methodical' => $this->report($story),
            'dry' => $this->dry($story),
            default => $this->reflective($story),
        };
    }

    private function report(VisitFacts $story): string
    {
        $entry = [
            __('New passage charted.', 'helm'),
            __('New route on file.', 'helm'),
            __('End of scan. New passage entered in the chart.', 'helm'),
        ][$story->variation];

        return $entry . ' ' . match (true) {
            $story->powerStops > 0 => sprintf(
                /* translators: %d: number of times scanning stopped for lack of power. */
                _n('%d power interruption during scanning.', '%d power interruptions during scanning.', $story->powerStops, 'helm'),
                $story->powerStops
            ),
            $story->attempts > 1 => sprintf(
                /* translators: %d: number of scan attempts. */
                __('Scan completed in %d attempts.', 'helm'),
                $story->attempts
            ),
            $story->missedSweeps > 0 => sprintf(
                /* translators: %d: number of unsuccessful sweeps. */
                _n('%d missed sweep.', '%d missed sweeps.', $story->missedSweeps, 'helm'),
                $story->missedSweeps
            ),
            $story->waypoints > 0 => __('Waypoint data recorded.', 'helm'),
            default => __('Direct connection.', 'helm'),
        };
    }

    private function dry(VisitFacts $story): string
    {
        return match (true) {
            $story->powerStops > 1 => [
                __('We know the power gauge by heart now. We also know a new way out.', 'helm'),
                __('Another power cut, another try. This time we got a line on the chart.', 'helm'),
                __('Several enforced breaks to admire the power gauge. One new passage.', 'helm'),
            ][$story->variation],
            $story->powerStops === 1 => __('The scanners ran out of power before we ran out of patience. New passage charted.', 'helm'),
            $story->attempts > 1 => __('We can finally cross “try again” off the list. New route charted.', 'helm'),
            $story->missedSweeps > 0 => __('For a while we had an excellent chart of empty space. Then a passage turned up.', 'helm'),
            $story->waypoints > 0 => __('We found a way through. A straight line would have been asking a lot.', 'helm'),
            default => [
                __('One less blank on the chart. Still plenty to go around.', 'helm'),
                __('A direct passage, right where we pointed the scanners. We’ll take it.', 'helm'),
                __('New route charted. The navigation computer has declined to look surprised.', 'helm'),
            ][$story->variation],
        };
    }

    private function reflective(VisitFacts $story): string
    {
        return match (true) {
            $story->powerStops > 1 => [
                __('More than once the power gave out and the sky went quiet. This time a passage came into view.', 'helm'),
                __('Each time the power ran low, we marked where to begin again. Today the line runs all the way through.', 'helm'),
                __('I remember the silence each time the scanners ran out of power. I’ll remember the sound of that last return longer.', 'helm'),
            ][$story->variation],
            $story->powerStops === 1 => __('The scanners fell silent for lack of power. We tried again and a new path took shape.', 'helm'),
            $story->attempts > 1 => __('We kept coming back to the same patch of sky. At last we could trace a way through.', 'helm'),
            $story->missedSweeps > 0 => __('For a while there was only silence. Then a new passage came into focus.', 'helm'),
            $story->waypoints > 0 => __('One waypoint at a time, we traced a passage through the dark.', 'helm'),
            default => [
                __('The stars look much the same. On our chart, two of them are a little closer now.', 'helm'),
                __('There was a blank between two stars when we arrived. We left a line of ink.', 'helm'),
                __('We traced a new passage here. I keep following it with my finger.', 'helm'),
            ][$story->variation],
        };
    }
}
