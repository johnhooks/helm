<?php

declare(strict_types=1);

namespace Tests\Wpunit\ShipLog;

use Helm\ShipLog\CaptainVoice;
use Helm\ShipLog\LogLines;
use Helm\ShipLog\ProceduralNarrator;
use Helm\ShipLog\SystemHistory;
use Helm\ShipLog\VisitFacts;
use lucatume\WPBrowser\TestCase\WPTestCase;

final class ProceduralNarratorTest extends WPTestCase
{
    public function test_same_facts_different_voices_and_stable_replays(): void
    {
        $narrator = new ProceduralNarrator();
        $entries = [];
        foreach (CaptainVoice::cases() as $voice) {
            $story = new VisitFacts(3, 2, 1, 0, $voice->value, 1, passages: 1);
            $entry = $narrator->narrate($story);
            $this->assertSame($entry, $narrator->narrate($story));
            $this->assertStringContainsString('power', strtolower($entry));
            $entries[] = $entry;
        }
        $this->assertCount(4, array_unique($entries));
    }

    public function test_shared_prose_stays_english_while_interface_labels_translate(): void
    {
        $translate = static fn (): string => 'Translated';
        add_filter('gettext_helm', $translate);
        try {
            $story = new VisitFacts(firstVisit: true);
            $this->assertSame('Translated', $story->details());
            $this->assertSame('Translated', CaptainVoice::Grump->label());
            $this->assertSame('My first visit to this system.', (new ProceduralNarrator())->narrate($story));
        } finally {
            remove_filter('gettext_helm', $translate);
        }
    }

    public function test_personal_firsts_and_discovery_totals_are_scoped_to_the_visit(): void
    {
        $lines = new LogLines(new VisitFacts(firstVisit: true), CaptainVoice::Neutral);
        foreach ($lines->reports() as $entry) {
            $this->assertMatchesRegularExpression('/\b(my|me|I)\b/i', $entry);
            $this->assertStringContainsStringIgnoringCase('first', $entry);
            $this->assertStringNotContainsString('recorded arrival', $entry);
        }
        $lines = new LogLines(new VisitFacts(discoveries: 3), CaptainVoice::Neutral);
        foreach ($lines->reports() as $entry) {
            $this->assertStringContainsString('3', $entry);
            $this->assertDoesNotMatchRegularExpression('/this (survey|scan)|one (survey|scan)/i', $entry);
        }
    }

    public function test_direct_passages_use_fresh_wording_before_repeating_a_report(): void
    {
        $narrator = new ProceduralNarrator();
        $story = new VisitFacts(attempts: 1, passages: 1);
        $reports = (new LogLines($story, CaptainVoice::Neutral))->reports();
        $recent = [];
        foreach ($reports as $_) {
            $entry = $narrator->narrate($story, new SystemHistory(recent: $recent));
            $this->assertNotContains($entry, $recent);
            array_unshift($recent, $entry);
        }
        $this->assertSame(end($recent), $narrator->narrate($story, new SystemHistory(recent: $recent)));
    }

    public function test_repetitions_cannot_suppress_first_arrivals_or_hard_won_passages(): void
    {
        $narrator = new ProceduralNarrator();
        foreach (CaptainVoice::cases() as $voice) {
            $recent = [];
            foreach (range(1, 12) as $i) {
                $facts = new VisitFacts(3, 2, 1, 0, $voice->value, $i, true, true, discoveries: 3, passages: 1);
                $line = $narrator->narrate($facts, new SystemHistory(60, 4, $recent));
                $this->assertStringStartsWith('First recorded arrival.', $line);
                $this->assertStringContainsString('power', strtolower($line));
                array_unshift($recent, $line);
            }
        }
    }

    public function test_one_power_interruption_survives_a_long_search_in_every_voice(): void
    {
        $narrator = new ProceduralNarrator();
        foreach (CaptainVoice::cases() as $voice) {
            $recent = [];
            foreach (range(0, 5) as $variation) {
                $facts = new VisitFacts(5, 1, voice: $voice->value, variation: $variation, passages: 1);
                $entry = $narrator->narrate($facts, new SystemHistory(40, 3, $recent, previousPassages: 1));
                $this->assertStringContainsString('5', $entry);
                $this->assertStringContainsStringIgnoringCase('power', $entry);
                $this->assertDoesNotMatchRegularExpression('/days|other names|previous|last report/i', $entry);
                array_unshift($recent, $entry);
            }
        }
    }

    public function test_mining_retry_takes_priority_over_a_repeat_survey(): void
    {
        $narrator = new ProceduralNarrator();
        foreach (CaptainVoice::cases() as $voice) {
            $mining = new VisitFacts(voice: $voice->value, miningRetry: true);
            $both = new VisitFacts(voice: $voice->value, discoveries: 2, emptySurveys: 1, miningRetry: true);
            $this->assertSame($narrator->narrate($mining), $narrator->narrate($both, new SystemHistory(previousDiscoveries: 3)));
        }
    }

    public function test_direct_routes_share_the_report_with_visit_totals(): void
    {
        foreach ([1 => 'one discovery', 3 => '3 discoveries'] as $count => $label) {
            $facts = new VisitFacts(attempts: 1, discoveries: $count, passages: 1);
            foreach ((new LogLines($facts, CaptainVoice::Neutral))->reports() as $report) {
                $this->assertStringContainsString($label, $report);
                $this->assertStringContainsString('direct', $report);
            }
        }
    }

    public function test_comparisons_require_the_same_public_signature_and_yield_to_new_work(): void
    {
        $narrator = new ProceduralNarrator();
        $now = 35 * DAY_IN_SECONDS;
        $prior = ['ship' => 2, 'name' => 'Aurora', 'published' => 0, 'text' => 'Old entry.', 'discoveries' => 2, 'passages' => 1];
        $history = SystemHistory::fromEntries($now, 2, 'Aurora', [$prior]);
        $find = new VisitFacts(discoveries: 1);
        $entry = $narrator->narrate($find, $history);
        $this->assertSame('Our last report here listed 2 discoveries. Add one more.', $entry);
        $this->assertSame(
            $narrator->narrate($find),
            $narrator->narrate($find, new SystemHistory(recent: [$entry], previousDiscoveries: 3))
        );
        $direct = new VisitFacts(attempts: 1, passages: 1);
        $this->assertStringContainsString('last report', $narrator->narrate($direct, $history));
        $otherStories = [
            new VisitFacts(firstVisit: true, discoveries: 1),
            new VisitFacts(discoveries: 1, emptySurveys: 1),
            new VisitFacts(attempts: 1, waypoints: 1, passages: 1),
        ];
        foreach ($otherStories as $facts) {
            $this->assertSame($narrator->narrate($facts), $narrator->narrate($facts, new SystemHistory(previousDiscoveries: 2, previousPassages: 1)));
        }
        $ambiguous = [
            SystemHistory::fromEntries($now, 2, 'New name', [$prior]),
            SystemHistory::fromEntries($now, 3, 'Aurora', [$prior]),
            SystemHistory::fromEntries($now, 2, 'Aurora', [['published' => $now - 1] + $prior, $prior]),
        ];
        foreach ($ambiguous as $blocked) {
            $this->assertSame(0, $blocked->previousDiscoveries);
            $this->assertSame(0, $blocked->previousPassages);
        }
    }

    public function test_a_quiet_log_does_not_establish_a_first_or_earn_a_transit_an_entry(): void
    {
        $narrator = new ProceduralNarrator();
        $facts = new VisitFacts(salvage: 1);
        $report = $narrator->narrate($facts);
        $this->assertSame('', $narrator->narrate(new VisitFacts(), new SystemHistory(90, 5)));
        $this->assertSame($report, $narrator->narrate($facts, new SystemHistory(29, 1)));
        $this->assertSame($report . ' First log entry in 30 days.', $narrator->narrate($facts, new SystemHistory(30, 2)));
    }

    public function test_do_not_repeat_a_personal_aside_when_the_count_changes(): void
    {
        $narrator = new ProceduralNarrator();
        $story = new VisitFacts(voice: 'grump', firstVisit: false, passages: 1);
        $entry = $narrator->narrate($story, new SystemHistory(otherSignatures: 3));
        $this->assertStringContainsString('3 other names', $entry);
        $next = $narrator->narrate($story, new SystemHistory(otherSignatures: 5, recent: [$entry]));
        $this->assertStringNotContainsString('other names', $next);
        $this->assertStringContainsString('route', $next);
    }

    public function test_new_variants_do_not_crowd_the_log_with_asides(): void
    {
        $narrator = new ProceduralNarrator();
        foreach (CaptainVoice::cases() as $voice) {
            $recent = [];
            foreach (range(0, 2) as $variation) {
                $facts = new VisitFacts(voice: $voice->value, variation: $variation, salvage: 1);
                $report = $narrator->narrate($facts, new SystemHistory(recent: $recent));
                $entry = $narrator->narrate($facts, new SystemHistory(40 + $variation, 4, $recent));
                if ($variation === 2) {
                    $this->assertSame($report, $entry);
                } else {
                    $this->assertStringContainsString((string) (40 + $variation), $entry);
                }
                array_unshift($recent, $entry);
            }
            $first = $narrator->narrate(new VisitFacts(voice: $voice->value, salvage: 1), new SystemHistory(otherSignatures: 3));
            $next = new VisitFacts(voice: $voice->value, variation: 1, salvage: 1);
            $this->assertSame(
                $narrator->narrate($next, new SystemHistory(recent: [$first])),
                $narrator->narrate($next, new SystemHistory(otherSignatures: 5, recent: [$first]))
            );
        }
    }

    public function test_returning_signatures_require_a_matching_report_in_the_window(): void
    {
        $now = 40 * DAY_IN_SECONDS;
        $entries = [
            ['ship' => 2, 'name' => 'Aurora', 'published' => $now - DAY_IN_SECONDS, 'text' => 'A'],
            ['ship' => 3, 'name' => 'Finch', 'published' => $now - 2 * DAY_IN_SECONDS, 'text' => 'B'],
            ['ship' => 2, 'name' => 'Aurora', 'published' => $now - 3 * DAY_IN_SECONDS, 'text' => 'C'],
            ['ship' => 1, 'name' => 'Peregrine', 'published' => $now - 30 * DAY_IN_SECONDS, 'text' => 'D'],
        ];
        $this->assertSame(2, SystemHistory::fromEntries($now, 1, 'Peregrine', $entries)->otherSignatures);
        $this->assertSame(0, SystemHistory::fromEntries($now - 1, 1, 'Peregrine', $entries)->otherSignatures);
        $this->assertSame(0, SystemHistory::fromEntries($now, 4, 'Peregrine', $entries)->otherSignatures);
        $this->assertSame(0, SystemHistory::fromEntries($now, 1, 'Other', $entries)->otherSignatures);
        array_pop($entries);
        $this->assertSame(0, SystemHistory::fromEntries($now, 1, 'Peregrine', $entries)->otherSignatures);
    }

    public function test_quiet_discoveries_vary_without_inventing_drama(): void
    {
        $narrator = new ProceduralNarrator();
        $ordinary = null;
        foreach (CaptainVoice::cases() as $captain) {
            $entries = [];
            foreach (range(0, 2) as $variation) {
                $entry = $narrator->narrate(new VisitFacts(1, 0, 0, 0, $captain->value, $variation, passages: 1));
                $this->assertDoesNotMatchRegularExpression('/power|missed|waypoint|first ever/i', $entry);
                $entries[] = $entry;
            }
            $this->assertCount(3, array_unique($entries));
            $ordinary ??= $entries;
            $this->assertSame($ordinary, $entries);
            $repeat = $narrator->narrate(new VisitFacts(passages: 1), new SystemHistory(recent: [$entries[0]]));
            $this->assertSame($entries[1], $repeat);
        }
    }
}
