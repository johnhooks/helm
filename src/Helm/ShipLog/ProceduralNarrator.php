<?php

declare(strict_types=1);

namespace Helm\ShipLog;

use Helm\ShipLog\Contracts\Narrator;

final class ProceduralNarrator implements Narrator
{
    public function narrate(VisitFacts $story, SystemHistory $history = new SystemHistory()): string
    {
        $voice = CaptainVoice::tryFrom($story->voice) ?? CaptainVoice::Neutral;
        $lines = new LogLines($story, $voice);
        $recent = array_map(self::mask(...), $history->recent);

        // A comparison replaces a routine report and takes the place of an aside.
        if (!$story->firstArrival) {
            $comparison = $this->choose($lines->followUp($history), $story->variation, $recent, limit: 1);
            if ($comparison !== '') {
                return $comparison;
            }
        }
        $reports = $lines->reports();
        if ($reports === [] && !$story->firstArrival) {
            return '';
        }
        $report = $this->choose($reports, $story->variation, $recent);
        if ($story->firstArrival) {
            if ($report === '') {
                return $this->choose($lines->arrivals(), $story->variation, $recent);
            }
            return "First recorded arrival. {$report}";
        }

        if ($story->powerStops >= 2 || $story->attempts >= 4) {
            return $report;
        }
        // Keep the same space for observations as the wording pool grows.
        if ($history->quietDays >= SystemHistory::QUIET_DAYS) {
            $note = $this->choose($lines->silence($history->quietDays), $story->variation, $recent, limit: 2);
        } elseif ($history->otherSignatures >= 2) {
            $note = $this->choose($lines->returning($history->otherSignatures), $story->variation, $recent, limit: 1);
        } else {
            return $report;
        }
        return $note === '' ? $report : "{$report} {$note}";
    }

    /**
     * Prefer a phrase that has been absent longest, even when the count changed.
     *
     * Optional observations stop after $limit distinct versions in recent history.
     *
     * @param list<string> $options
     * @param list<string> $recent
     */
    private function choose(array $options, int $variation, array $recent, ?int $limit = null): string
    {
        $fresh = '';
        $seen = 0;
        $best = '';
        $oldest = -1;
        foreach ($options as $index => $_) {
            $text = $options[($variation + $index) % count($options)];
            $phrase = self::mask($text);
            foreach ($recent as $age => $entry) {
                if (str_contains($entry, $phrase)) {
                    $seen++;
                    if ($seen === $limit) {
                        return '';
                    }
                    if ($age > $oldest) {
                        $oldest = $age;
                        $best = $text;
                    }
                    continue 2;
                }
            }
            if ($limit === null) {
                return $text;
            }
            if ($fresh === '') {
                $fresh = $text;
            }
        }
        return $fresh === '' ? $best : $fresh;
    }

    private static function mask(string $text): string
    {
        return (string) preg_replace('/\d+/', '#', strtolower($text));
    }
}
