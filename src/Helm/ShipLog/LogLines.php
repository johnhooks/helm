<?php

declare(strict_types=1);

namespace Helm\ShipLog;

/** The published log is shared English fiction. Interface labels are translated separately. */
final readonly class LogLines
{
    public function __construct(private VisitFacts $facts, private CaptainVoice $voice)
    {
    }

    /** @return list<string> */
    public function reports(): array
    {
        $f = $this->facts;
        $legs = $f->waypoints + 1;
        $finds = self::discoveries($f->discoveries);
        return match (true) {
            $f->passages > 0 && $f->powerStops >= 2 => $this->power(),
            $f->passages > 0 && $f->attempts >= 4 && $f->powerStops === 1 => $this->interrupted(),
            $f->passages > 0 && $f->attempts >= 4 => $this->persistence(),
            $f->passages > 0 && $f->powerStops > 0 => [
                'One stop for power before we finished charting the passage.',
                'Resumed the scan after a power interruption and mapped the route.',
                'Low power interrupted the scan. The passage is on the chart.',
                'We picked up the search after a power stop and found a way through.',
                "The route took {$f->attempts} attempts, including one stop for power.",
                "One scan ended early for lack of power. We finished the route on attempt {$f->attempts}.",
            ],
            $f->salvage > 0 && $f->failedRecoveries > 0 => [
                'Recovered equipment on a later attempt at the same wreck.',
                'An earlier salvage run came back empty. This one brought equipment aboard.',
                'Tried the wreck again and recovered salvage.',
                'Salvage secured after an empty haul.',
                'Recovered equipment after an empty salvage run.',
                'An empty haul, then a successful recovery.',
            ],
            $f->miningRetry => $this->mining(),
            $f->discoveries > 0 && $f->emptySurveys > 0 => [
                'An earlier scan drew a blank. A later one found something new.',
                'Logged a discovery after an empty scan.',
                'A follow-up scan added to the survey record.',
                'A later pass turned up a new find.',
                'An empty scan, then a new find.',
                'We made a discovery on a repeat scan.',
                'Scanned again and added to the catalog.',
                'A new find after a blank pass.',
            ],
            $f->passages > 1 => [
                "Charted {$f->passages} new passages.",
                "Added {$f->passages} routes to the chart.",
                "We found {$f->passages} new ways through.",
                "Route scans yielded {$f->passages} new passages.",
                "Our chart gained {$f->passages} routes here.",
                "Mapped {$f->passages} passages during this visit.",
            ],
            $f->passages > 0 && $f->attempts > 1 => [
                "Passage charted in {$f->attempts} attempts.",
                "Mapped the route on attempt {$f->attempts}.",
                "It took {$f->attempts} tries to trace the passage.",
                "Attempt {$f->attempts} gave us the route.",
                "Try {$f->attempts} put the passage on the chart.",
                "Route confirmed after {$f->attempts} attempts.",
            ],
            $f->passages > 0 && $f->missedSweeps >= 2 => [
                "After {$f->missedSweeps} empty sweeps we picked up the route.",
                "Passage confirmed after {$f->missedSweeps} misses.",
                "{$f->missedSweeps} missed sweeps before the passage showed up.",
                "We kept scanning through {$f->missedSweeps} misses and found a route.",
                "The scan missed {$f->missedSweeps} times before we mapped the passage.",
                "A new route on the chart despite {$f->missedSweeps} empty sweeps.",
            ],
            $f->passages > 0 && $f->waypoints > 1 => [
                "Charted a route through {$f->waypoints} waypoints.",
                "The new route includes {$f->waypoints} waypoints.",
                "We linked {$f->waypoints} waypoints into a new passage.",
                "Mapped a route with {$f->waypoints} intermediate stops.",
                "Our chart shows {$f->waypoints} waypoints along the passage.",
                "Traced the route in {$legs} legs.",
                "{$f->waypoints} waypoints between the ends of the new passage.",
                "The scan linked {$f->waypoints} waypoints along the route.",
            ],
            $f->passages > 0 && $f->waypoints === 1 => [
                'The route passes through a single waypoint.',
                'One waypoint on the new route.',
                'Mapped the passage in two legs.',
                'One waypoint joins the two legs of the new route.',
                'Mapped a passage with one intermediate stop.',
                'Two legs make up the new route.',
            ],
            $f->passages > 0 && $f->discoveries > 0 => [
                "We charted a direct passage and logged {$finds}.",
                "This visit added {$finds} to the catalog and a direct route to the chart.",
                "We recorded {$finds} here and mapped a direct passage.",
                "One direct passage and {$finds} on this visit.",
            ],
            $f->passages > 0 => [
                'Charted a direct passage.',
                'Mapped a direct route.',
                'New passage charted.',
                'We found a direct passage.',
                'New route, one leg from end to end.',
                'Added a direct link to the chart.',
                'No intermediate stops on the new passage.',
                'The passage takes just one leg.',
                'Direct passage confirmed.',
                'Plotted a new route with no stops along the way.',
                'The scan confirmed a direct passage.',
                'Our chart now shows a direct link.',
            ],
            $f->discoveries > 0 && $f->salvage > 0 => [
                'Made a discovery and recovered salvage.',
                'Brought salvage aboard and logged a new find.',
                'Survey updated. Equipment recovered from a wreck.',
                'Our visit yielded a discovery and salvage.',
                'Salvage aboard and a new find on record.',
                'Recovered equipment and added to the survey log.',
            ],
            $f->discoveries > 1 => [
                "Logged {$f->discoveries} discoveries during this visit.",
                "{$f->discoveries} new finds here.",
                "Added {$f->discoveries} finds to the survey record.",
                "Our catalog grew by {$f->discoveries} entries at this star.",
                "We made {$f->discoveries} discoveries here.",
                "This visit yielded {$f->discoveries} new findings.",
                "We counted {$f->discoveries} new finds at this stop.",
                "This stop added {$f->discoveries} discoveries to our log.",
            ],
            $f->discoveries > 0 => [
                'Logged a new discovery.',
                'Survey turned up a new find.',
                'One new find on record.',
                'We found something new here.',
                'Added one discovery to our catalog.',
                'The scan yielded a new find.',
                'One discovery on this visit.',
                'We recorded a single new finding.',
            ],
            $f->salvage > 0 => [
                'Recovered equipment from a wreck.',
                'Salvage brought aboard.',
                'Salvage run successful.',
                'We took equipment off a wreck.',
                'The wreck yielded salvage.',
                'Transferred salvage to the ship.',
                'Salvaged equipment here.',
                'We brought back salvage from this system.',
                'A successful recovery from a wreck.',
                'Salvage secured.',
            ],
            $f->firstVisit && !$f->firstArrival => [
                'My first visit to this system.',
                'First time here for me.',
                'This is my first visit here.',
                'My first call here.',
                'My first time at this star.',
                'I logged my first visit here.',
                'First visit to this star in my log.',
                'My first stop at this star.',
            ],
            default => [],
        };
    }

    /** @return list<string> */
    public function followUp(SystemHistory $history): array
    {
        $f = $this->facts;
        if ($f->firstVisit || $f->salvage > 0 || $f->miningRetry || $f->emptySurveys > 0 || $f->powerStops > 0) {
            return [];
        }
        if ($f->passages === 0 && $f->discoveries > 0 && $history->previousDiscoveries > 0) {
            $before = self::discoveries($history->previousDiscoveries);
            $more = $f->discoveries === 1 ? 'one more' : "{$f->discoveries} more";
            return [
                "Our last report here listed {$before}. Add {$more}.",
                "Our previous entry here recorded {$before}. This visit turned up {$more}.",
            ];
        }
        if (
            $history->previousPassages > 0 && $f->passages === 1 && $f->attempts === 1
            && $f->waypoints === 0 && $f->missedSweeps < 2 && $f->discoveries === 0
        ) {
            return [
                'A direct route this time. Our last report here listed a passage too.',
                'Our last entry here listed a new passage. We’ve charted another, one leg end to end.',
            ];
        }
        return [];
    }

    /** @return list<string> */
    public function arrivals(): array
    {
        return match ($this->voice) {
            CaptainVoice::Neutral => ['First recorded arrival.', 'First recorded arrival in this system.'],
            CaptainVoice::Grump => [
                'First recorded arrival. I suppose that makes us the welcoming committee.',
                'First recorded arrival. I’ll keep the speech short.',
                'First recorded arrival. No pressure to spell the name right.',
            ],
            CaptainVoice::Hero => [
                'First recorded arrival. To the next ship through, welcome!',
                'First recorded arrival. Here’s to the ships that follow.',
                'First recorded arrival. That one’s ours!',
            ],
            CaptainVoice::Scientist => [
                'First recorded arrival. Our visit sets the baseline.',
                'First recorded arrival. The record says nothing about earlier traffic.',
                'First recorded arrival for this system.',
            ],
        };
    }

    /** @return list<string> */
    private function power(): array
    {
        $stops = $this->facts->powerStops;
        $tries = $this->facts->attempts;
        return match ($this->voice) {
            CaptainVoice::Neutral => [
                "Charted a passage in {$tries} attempts, with {$stops} stops for power.",
                "Low power ended {$stops} scans. Attempt {$tries} completed the route.",
                "We mapped the passage on try {$tries} after {$stops} power interruptions.",
                "Route confirmed. We stopped {$stops} times for power during the search.",
                "We charted the passage in {$tries} attempts. Power ran short on {$stops} of them.",
            ],
            CaptainVoice::Grump => [
                $tries === 3 && $stops === 2
                    ? 'Three tries. Two stops for power. One line on the chart.'
                    : "One new line on the chart. Only took {$tries} tries and {$stops} stops for power.",
                "After {$stops} interruptions we know the power gauge by heart. We know the route now, too.",
                "{$stops} power stops. All that for one line on the chart.",
                "Try {$tries} gave us the passage. I’d like {$stops} tries back from the power supply.",
                "Low power cut the scan short {$stops} times. I prefer the part where we found the route.",
            ],
            CaptainVoice::Hero => [
                $tries === 3 && $stops === 2
                    ? 'Twice we had to stop for power. On the third try we put the passage on the map.'
                    : "Low power stopped us {$stops} times. We kept at it and charted the passage!",
                "On attempt {$tries} we put the passage on the map. We kept going after {$stops} stops for power.",
                "Power stopped us {$stops} times. We still charted the route!",
                "We charted it! That line took {$tries} tries and {$stops} stops for power.",
                "{$stops} times we had to stop for power. We kept coming back until we found the way through.",
            ],
            CaptainVoice::Scientist => [
                "Of {$tries} scans, {$stops} ended at the power limit. The last resolved the passage.",
                "Passage mapped in {$tries} attempts. Power limited {$stops} of them.",
                "Route confirmed on attempt {$tries}. Low power accounts for {$stops} earlier stops.",
                "The line on the chart is continuous. The scan record shows {$stops} breaks for power.",
                "Route mapped. Of {$tries} attempts, {$stops} ended for lack of power.",
            ],
        };
    }

    private static function discoveries(int $count): string
    {
        return $count === 1 ? 'one discovery' : "{$count} discoveries";
    }

    /** @return list<string> */
    private function interrupted(): array
    {
        $tries = $this->facts->attempts;
        return match ($this->voice) {
            CaptainVoice::Neutral => [
                "It took us {$tries} attempts to chart the passage, with one stop for power.",
                "Power ran short on one scan. We mapped the route on try {$tries}.",
                "Route mapped after {$tries} attempts and one power interruption.",
                "Passage mapped on attempt {$tries}. One earlier scan ran short of power.",
            ],
            CaptainVoice::Grump => [
                "{$tries} tries for one passage. I can blame the power supply for one of them.",
                "The passage took {$tries} tries. Low power gets the blame for exactly one.",
                "Lost one scan to low power. Took us {$tries} tries in all to chart the route.",
                "Route found on try {$tries}. One stop for power was plenty.",
            ],
            CaptainVoice::Hero => [
                "We lost one scan to low power but kept at it. On try {$tries} we charted the passage!",
                "We found the route on attempt {$tries}! One power stop along the way.",
                "We came back from a power stop to put the passage on the chart. It took {$tries} tries.",
                "One power stop and {$tries} attempts in all. We found our way through!",
            ],
            CaptainVoice::Scientist => [
                "Only one of {$tries} scans ended at the power limit. The last resolved the route.",
                "Passage confirmed on attempt {$tries}. Low power explains one earlier stop.",
                "One power interruption in {$tries} attempts to trace the passage.",
                "The route resolved on scan {$tries}. One earlier scan ended for lack of power.",
            ],
        };
    }

    /** @return list<string> */
    private function mining(): array
    {
        return match ($this->voice) {
            CaptainVoice::Neutral => [
                'Mining succeeded on a repeat attempt.',
                'A later run at the same deposit brought material aboard.',
                'We tried the deposit again and extracted material.',
                'Extracted material after an earlier attempt came up empty.',
            ],
            CaptainVoice::Grump => [
                'Back to the same deposit. At least we got something out of it this time.',
                'Another run at that deposit. Finally, something to show for it.',
                'We got material out of the deposit this time. I prefer that to coming back empty.',
            ],
            CaptainVoice::Hero => [
                'We went back to the deposit and brought material aboard!',
                'An empty run didn’t stop us. We tried the deposit again and brought material aboard!',
                'We kept at it. This time the mining run paid off!',
            ],
            CaptainVoice::Scientist => [
                'Same deposit, different result. The repeat run yielded material.',
                'An earlier run yielded nothing. Extraction succeeded at the same deposit.',
                'Extraction succeeded on a later attempt at the same deposit.',
            ],
        };
    }

    /** @return list<string> */
    private function persistence(): array
    {
        $tries = $this->facts->attempts;
        return match ($this->voice) {
            CaptainVoice::Neutral => [
                "Charted the route on attempt {$tries}.",
                "The passage took {$tries} attempts to map.",
                "We traced the route in {$tries} attempts.",
                "Route scan complete after {$tries} attempts.",
            ],
            CaptainVoice::Grump => [
                "A new passage. Took us {$tries} tries to draw one line.",
                "Attempt {$tries} gave us the route. About time.",
                "I’ll spare you the earlier attempts. We charted the passage on try {$tries}.",
                "{$tries} tries for a passage. There’s the short version.",
            ],
            CaptainVoice::Hero => [
                "We stayed with it for {$tries} attempts. The passage is on the chart!",
                "On try {$tries}, we found the way through!",
                "That route took {$tries} tries. We saw it through.",
                "A hard-earned passage! We finished the scan on attempt {$tries}.",
            ],
            CaptainVoice::Scientist => [
                "Passage confirmed on attempt {$tries}.",
                "The route came into focus on scan {$tries}.",
                "The scan record shows a complete path on attempt {$tries}.",
                "One complete passage in {$tries} attempts.",
            ],
        };
    }

    /** @return list<string> */
    public function silence(int $days): array
    {
        return match ($this->voice) {
            CaptainVoice::Neutral => [
                "First log entry in {$days} days.",
                "{$days} days since the last report.",
                "The last entry here was {$days} days ago.",
                "This report ends a {$days}-day gap in the log.",
            ],
            CaptainVoice::Grump => [
                "{$days} days between entries. Plenty of room to write.",
                "Took {$days} days to get another line in this log.",
                "{$days} days without a report. That was a quick read.",
                "The last entry is {$days} days old. No danger of running out of space.",
            ],
            CaptainVoice::Hero => [
                "After {$days} days, the log is alive again!",
                "We broke a {$days}-day silence in the log.",
                "We get to make the first entry in {$days} days!",
                "A fresh line in the log after {$days} days!",
            ],
            CaptainVoice::Scientist => [
                "This report follows the last by {$days} days.",
                "The previous report is {$days} days old.",
                "The interval between reports is {$days} days.",
                "The gap in the record spans {$days} days.",
            ],
        };
    }

    /** @return list<string> */
    public function returning(int $count): array
    {
        return match ($this->voice) {
            CaptainVoice::Neutral => [
                "{$count} other names in the log since our last entry.",
                "We found {$count} other names between our reports.",
                "The log shows {$count} other names since we last signed.",
                "I count {$count} other names since we last signed.",
            ],
            CaptainVoice::Grump => [
                "{$count} other names since we last signed. So much for a quiet log.",
                "Our old entry is buried under {$count} other names.",
                "{$count} other names between our entries. At least I’m not doing all the writing.",
                "Our last entry is back there somewhere, behind {$count} other names.",
            ],
            CaptainVoice::Hero => [
                "Since our last report, {$count} other names have joined ours in the log!",
                "Good to see {$count} other names between our entries!",
                "We’re back, and the log has {$count} other names since our last report.",
                "Here’s to the {$count} other names that appear between our reports!",
            ],
            CaptainVoice::Scientist => [
                "Counted {$count} distinct signatures between our reports.",
                "I count {$count} other names since our previous report.",
                "The entries between ours carry {$count} distinct signatures.",
                "Since our last report I find {$count} distinct signatures here.",
            ],
        };
    }
}
