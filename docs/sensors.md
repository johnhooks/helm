# Sensors

## Overview

Sensors are the ship's eyes. They gather data about the universe - distant stars, nearby ships, planetary compositions, hidden anomalies. Without sensors, you're flying blind.

Sensors serve two primary exploration functions:

1. **Route scanning** - Detecting waypoints between stars for navigation
2. **System surveys** - Analyzing planets, resources, and points of interest

These roles want different things from sensors, creating a meaningful equipment choice.

## The Tradeoff: Range vs Resolution

A sensor array can be optimized for distance or detail, but not both.

**Long-range sensors** see further:

-   More effective when searching toward distant stars
-   More useful discovery opportunity at long distances
-   But: System surveys are slow and less detailed

**High-resolution sensors** see deeper:

-   Fast, thorough system surveys
-   Detect hidden resources and anomalies
-   But: Limited range for route scanning

This creates two distinct exploration roles.

## Exploration Roles

### Scout

Scouts push into unknown space, discovering routes for others to follow.

**Priorities:**

-   Reach distant stars
-   Reveal waypoints quickly
-   Map the frontier

**Ideal sensors:** Long-range
**Ideal core:** Epoch-R (fast regen for frequent scanning)
**Ideal drive:** DR-705 Boost (cover ground quickly)

_"First to arrive, first to file the route, first to move on."_

### Surveyor

Surveyors thoroughly document what's in each system - planets, resources, opportunities.

**Priorities:**

-   Complete system surveys
-   Find hidden resources
-   Generate detailed data

**Ideal sensors:** High-resolution
**Ideal core:** Epoch-E (patient, long-lasting)
**Ideal drive:** DR-305 Economy (in no hurry)

_"The scout found the system. I found the platinum deposits."_

## Sensor Types

First-generation sensors come from three competing manufacturers — **Deep Scan Dynamics**, **Versa Instruments**, and **Acuity Systems** — each optimizing for different use cases. See `manufacturers.md` for their full stories. All are Mk I (first generation) — future upgrades will be Mk II, III, etc.

| Model    | Base Range | Survey Speed | Accuracy | Character               |
| -------- | ---------- | ------------ | -------- | ----------------------- |
| DSC Mk I | 7 ly       | 2x time      | 60%      | _"What's out there?"_   |
| VRS Mk I | 5 ly       | 1x           | 70%      | _"Jack of all trades."_ |
| ACU Mk I | 3 ly       | 0.5x time    | 85%      | _"What's down there?"_  |

_Starting values subject to balancing._

The catalog range is a performance scale, not a route-scan targeting cutoff. It scales with core output: efficiency mode (70% output) gives a VRS Mk I a 3.5 ly reference scale instead of 5 ly. Searching farther remains possible, but difficulty, time, and power determine practical reach.

### DSC Mk I (DeepScan)

Optimized for distance and sustained exploration. Can afford long searches that
are impractical for other sensor configurations.

-   Route scanning: Strong distant-search capability; 7 ly reference scale
-   System surveys: Slow and basic
-   Good for: Scouts, frontier exploration, route discovery
-   Route scan base draw: 6 MJ/hour for efficient sustained exploration

### ACU Mk I (Acuity)

Optimized for detail. Produces thorough surveys quickly.

-   Route scanning: Best suited to nearby searches; 3 ly reference scale
-   System surveys: Fast and comprehensive
-   Good for: Surveyors, resource hunting, thorough exploration
-   Planned specialization: In-system surveys and eventually in-system PvP scanning
-   Route scan base draw: 24 MJ/hour; short route searches spend reserves,
    while long searches usually exhaust power before completing

### VRS Mk I (Versa)

The baseline. Adequate at both roles.

-   Route scanning: Moderate distance capability; 5 ly reference scale
-   System surveys: Normal speed
-   Good for: General purpose, new players, balanced builds
-   Route scan base draw: 12 MJ/hour, between ACU and DSC

## Power Consumption

Route scanning draws regenerating ship power, charged at five-minute checkpoints.
Normal intensity draws the module's catalog `rate` before power-mode scaling.
Base rates are DSC 6, VRS 12, and ACU 24 MJ/hour. An exponential multiplier adds
draw with elapsed time and distance. Economy reduces draw
and acquisition; fast intensity doubles acquisition and quadruples draw. Core
recharge and stored reserves determine whether scanning is sustainable. Scanning
does not consume core life. System survey costs remain separate.

### Module power roles

Module-specific route scan draw reinforces the different sensor roles:

| Module | Intended active power behavior              | Intended route-scanning outcome                                                                                              |
| ------ | ------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| ACU    | High draw, suited to focused in-system work | Nearby routes remain useful but spend a substantial part of the reserve; distant routes usually outlast the ship's endurance |
| DSC    | Efficient sustained operation               | Supports the long searches needed for exploration and distant route discovery                                                |
| VRS    | Moderate draw                               | A compromise between sustained exploration and in-system specialization                                                      |

The initial reference ship uses Epoch-S, tier-3 navigation, 100 MJ capacity and
starting charge, normal intensity, and normal power mode. Recharge is 10 MJ/hour.
Draw increases from the module's base rate as scanning continues, with a faster
exponential rise for targets farther relative to effective sensor range. It
doubles every eight hours at the reference distance. There is no artificial cap;
the operation stops when a checkpoint is unaffordable. A low initial draw does
not promise indefinite endurance. Retunes and discoveries preserve elapsed time.

The tuning target is majority completion at 0.5 and approximately 2.4 ly with
ACU, and majority exhaustion before completing 6.5 ly. Production simulation used
30 trials per corridor seed, three seeds at each distance, and the reference
configuration. Full-route completions with the exponential rule were:

| Module | 0.5 ly | 2.4 ly | 6.5 ly |
| ------ | ------ | ------ | ------ |
| DSC    | 90/90  | 90/90  | 90/90  |
| VRS    | 90/90  | 90/90  | 7/90   |
| ACU    | 90/90  | 57/90  | 0/90   |

ACU's mean reserves after each attempt were approximately 85, 21, and 1.3 MJ
respectively. Seeds were `module-power-a`, `module-power-b`, and `module-power-c`.
The draft preview charts the next connection, so its chance can be much higher
than the full-route completion rate in this table.

These samples support the initial rates, not guaranteed completion probabilities.
Lucky discoveries and partial routes remain possible; distance is not a cutoff.
Power exhaustion means depleted scanning reserves, not hull destruction or
permanent core loss.

Core recharge, capacity, initial charge, navigation equipment, and operating mode
all affect this outcome. A stronger supporting configuration may sustain ACU
longer. The catalog rates are initial balance values and can be tuned further.

ACU does not need a nearby route-speed advantage over DSC to justify its role.
Its intended strengths are system surveys and later in-system PvP scanning,
whose production mechanics are separate future work. The current route timing
spread is consistent with those roles. See the [scanning idea](ideas/route-scanning.md)
for evaluation goals. Reusable comparisons are deferred to the
[ship simulator comparison task](../.plans/tasks/ship-02-add-ship-configuration-comparison.md).

## How Sensors Affect Route Scanning

Range contributes to search difficulty rather than rejecting distant targets.
Accuracy contributes to acquisition rate. Navigation skill and efficiency also
increase acquisition. Survey speed is not a route-speed multiplier.

Work builds discovery opportunity during one-hour sweeps. Missing a checkpoint
preserves work; retuning after a missed crest retains 85%. Discovery resets work
and advances the search toward the destination. Even impractically difficult
searches retain a lucky chance, but may exhaust reserves before producing a result.

Scheduled operating values remain committed until their checkpoint; following
checkpoints use current ship equipment and mode. See [route scan sweeps](dev/route-scan-work.md)
for equations, action fields, power accounting, and current tuning.

## How Sensors Affect System Surveys

When surveying a star system (planets, resources, anomalies):

**Survey speed** - How quickly you complete scan milestones

-   SR-H completes surveys in half the time
-   SR-L takes twice as long

**Survey depth** - What you can detect

-   High-res sensors might reveal hidden resources or anomalies
-   Long-range sensors get basic data only

Survey results are private and tradeable, with permanent discovery credit (see system-scanning.md).

## Detection

Beyond exploration, sensors provide awareness:

-   **Ship detection** - See other ships in the area
-   **Derelict detection** - Find abandoned ships for salvage
-   **Hazard warning** - Early warning of navigation dangers
-   **Anomaly detection** - Discover unusual phenomena

Detection range scales with sensor range. A long-range sensor sees ships further out. A high-res sensor might identify ship types more accurately at close range.

## Passive vs Active

Sensors have two modes:

**Passive** (always on, free):

-   Basic detection within short range
-   No power cost
-   Doesn't reveal your position

**Active** (manual, costs power):

-   Full range and capability
-   Route scanning and system surveys require active mode
-   May be detectable by others (future PvP consideration)

You're never completely blind, but meaningful scanning requires power investment.

## Future Considerations

### Sensor Upgrades

Could sensors be enhanced with modules?

-   Extended range boosters
-   Resolution enhancers
-   Power efficiency improvements
-   Specialized detection (minerals, life signs, anomalies)

### Sensor Damage

Could sensors be damaged?

-   Failed jumps might stress sensor arrays
-   Combat damage
-   Degradation over time?
-   Repair vs replace decisions

### Stealth and Detection

If PvP becomes relevant:

-   Active scanning reveals your position
-   Some ships might optimize for low sensor signature
-   Cat-and-mouse gameplay between detection and stealth

### Mark Progression

-   **Mk II** — Each archetype improves. DSC Mk II sees further (24 ly) with less survey penalty (1.6x instead of 2.0x). ACU Mk II gains moderate range (8 ly) while keeping its precision edge. The identities persist; the weaknesses soften.
-   **Mk III** — Endgame sensors. A DSC Mk III has extreme range with reasonable survey speed. An ACU Mk III is competitive in range while remaining surgical. The gap between archetypes narrows but never closes — the tradeoff always matters.

**New archetypes at higher marks:**

-   **MIL (Military Detection Array)** — Appears at Mk II. Optimized for ship detection and tracking, not exploration. Short range for route scanning, but identifies ship types, loadouts, and heading at distance. The combat pilot's sensor.
-   **Science arrays** — Anomaly analysis, research bonuses, unknown signal decryption. The surveyor who wants to understand, not just catalog.

### Crossover Sensors

Manufacturers from other domains build sensors that reflect their home expertise:

-   An Epoch sensor that draws from core life instead of power — scan endlessly if you're willing to burn the core
-   A DSC shield that boosts passive sensor range while active — the defense company that couldn't stop thinking about distance
-   See `manufacturers.md` for the full crossover concept

### Specialized Arrays

Beyond the founding manufacturers:

-   **Mining sensors** — Bonus to resource detection and composition analysis
-   **Combat sensors** — Tracking, targeting, signature analysis
-   **Science sensors** — Anomaly analysis, research bonuses
