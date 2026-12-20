# Sensors

## Overview

Sensors are the ship's eyes. They gather data about the universe - distant stars,
nearby ships, planetary compositions, hidden anomalies. Without sensors, you're
flying blind.

Sensors serve two primary exploration functions:

1. **Route scanning** - Detecting waypoints between stars for navigation
2. **System surveys** - Analyzing planets, resources, and points of interest

These roles want different things from sensors, creating a meaningful equipment
choice.

## Specialization

Route reach, broad coverage and detailed contact analysis are different strengths.
All modules can survey and run both searches together. Sensor specialization changes
speed and energy investment rather than creating an equipment gate.

| Module   | Route reference range | Survey study/hour | Resource study/hour | Salvage study/hour | Route accuracy |
| -------- | --------------------: | ----------------: | ------------------: | -----------------: | -------------: |
| DSC Mk I |                  7 ly |               1.0 |             **1.4** |                0.7 |            60% |
| VRS Mk I |                  5 ly |           **1.3** |                 1.0 |                1.0 |            70% |
| ACU Mk I |                  3 ly |               0.9 |                 0.7 |            **3.5** |            85% |

Study rates are before core output. Route accuracy belongs to the route acquisition
model, not a flat system discovery chance. These are initial balance values.

Reference range scales with core output and contributes to route difficulty; it is
not a targeting cutoff. Distance, time, power and supporting equipment determine
practical reach. The legacy duration multiplier is not the system survey rate.

### DSC Mk I (DeepScan)

For the miner/explorer: strong route discovery and efficient resource searching. Its
long observation style also supports future passive listening and tracking faint or
infrequent ship emissions. It takes longer to resolve salvage contacts.

-   Route reference range: 7 ly; base route draw: 6 MJ/hour.
-   Base system scan draw: 10 MJ/hour.
-   Future passive specialization is a separate capability, not inferred from ore
    scanning.

### VRS Mk I (Versa)

For broad system surveying and versatile exploration. VRS catalogs major bodies
fastest while remaining competent at resource and salvage searching. It should
provide balanced future contact awareness rather than winning every PvP role.

-   Route reference range: 5 ly; base route draw: 12 MJ/hour.
-   Base system scan draw: 10 MJ/hour.
-   Its general survey strength must be useful without making it mandatory before
    focused searches.

### ACU Mk I (Acuity)

For salvage and detailed examination of contacts. ACU resolves wrecks quickly, with
higher draw limiting endurance. Future active PvP search and targeting detail share
this identity: find active ships quickly, but expose yourself through emissions. It
is not the best broad survey or resource scanner.

-   Route reference range: 3 ly; base route draw: 24 MJ/hour.
-   Base system scan draw: 16 MJ/hour.
-   Nearby routes remain possible at substantial cost; long searches may exhaust
    reserves.

See [system scanning](system-scanning.md) for focus progression, retained work,
energy equations and future active/passive distinctions. Active detection, passive
sensitivity and emitted signature remain separate future stats. A dedicated passive
unit may eventually outperform DSC at listening while sacrificing exploration.

## Power Consumption

Route scanning draws regenerating ship power, charged at five-minute checkpoints.
Normal intensity draws the module's catalog `rate` before power-mode scaling. Base
rates are DSC 6, VRS 12, and ACU 24 MJ/hour. An exponential multiplier adds draw
with elapsed time and distance. Economy reduces draw and acquisition; fast intensity
doubles acquisition and quadruples draw. Core recharge and stored reserves determine
whether scanning is sustainable. Scanning does not consume core life. System survey
costs remain separate.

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
exponential rise for targets farther relative to effective sensor range. It doubles
every eight hours at the reference distance. There is no artificial cap; the
operation stops when a checkpoint is unaffordable. A low initial draw does not
promise indefinite endurance. Retunes and discoveries preserve elapsed time.

The tuning target is majority completion at 0.5 and approximately 2.4 ly with ACU,
and majority exhaustion before completing 6.5 ly. Production simulation used 30
trials per corridor seed, three seeds at each distance, and the reference
configuration. Full-route completions with the exponential rule were:

| Module | 0.5 ly | 2.4 ly | 6.5 ly |
| ------ | ------ | ------ | ------ |
| DSC    | 90/90  | 90/90  | 90/90  |
| VRS    | 90/90  | 90/90  | 7/90   |
| ACU    | 90/90  | 57/90  | 0/90   |

ACU's mean reserves after each attempt were approximately 85, 21, and 1.3 MJ
respectively. Seeds were `module-power-a`, `module-power-b`, and `module-power-c`.
The draft preview charts the next connection, so its chance can be much higher than
the full-route completion rate in this table.

These samples support the initial rates, not guaranteed completion probabilities.
Lucky discoveries and partial routes remain possible; distance is not a cutoff.
Power exhaustion means depleted scanning reserves, not hull destruction or permanent
core loss.

Core recharge, capacity, initial charge, navigation equipment, and operating mode
all affect this outcome. A stronger supporting configuration may sustain ACU longer.
The catalog rates are initial balance values and can be tuned further.

ACU does not need a nearby route-speed advantage over DSC to justify its role. Its
intended strengths are detailed salvage searching and later active in-system PvP
scanning. VRS leads broad surveys; DSC leads resource searching. The current route
timing spread is consistent with those roles. See the
[scanning idea](ideas/route-scanning.md) for evaluation goals. Reusable comparisons
are deferred to the
[ship simulator comparison task](../.plans/tasks/ship-02-add-ship-configuration-comparison.md).

## How Sensors Affect Route Scanning

Range contributes to search difficulty rather than rejecting distant targets.
Accuracy contributes to acquisition rate. Navigation skill and efficiency also
increase acquisition. Survey speed is not a route-speed multiplier.

Work builds discovery opportunity during one-hour sweeps. Missing a checkpoint
preserves work; retuning after a missed crest retains 85%. Discovery resets work and
advances the search toward the destination. Even impractically difficult searches
retain a lucky chance, but may exhaust reserves before producing a result.

Scheduled operating values remain committed until their checkpoint; following
checkpoints use current ship equipment and mode. See
[route scan sweeps](dev/route-scan-work.md) for equations, action fields, power
accounting, and current tuning.

## How Sensors Affect System Scans

VRS leads broad system surveys, DSC leads resource searches, and ACU leads salvage
searches. Every System Scan advances both searches. Their independent work rates and
base system draw are defined in the sensor catalog, separate from route range, route
draw and route acquisition accuracy. See [system scanning](system-scanning.md) for
current rates, continuous progression and future active/passive PvP roles.

The legacy duration multiplier is not used by continuous system scans. Sensor slots
`mult_b`, `mult_c`, `mult_e` store survey, resource and salvage work rates; `mult_f`
stores base system draw in MJ/hour. `mult_d` retains its reserved DSP meaning. Route
fields remain unchanged.

## Detection

Beyond exploration, sensors provide awareness:

-   **Ship detection** - See other ships in the area
-   **Derelict detection** - Find abandoned ships for salvage
-   **Hazard warning** - Early warning of navigation dangers
-   **Anomaly detection** - Discover unusual phenomena

Detection range scales with sensor range. A long-range sensor sees ships further
out. A high-res sensor might identify ship types more accurately at close range.

## Passive vs Active

These detection modes are future design goals; system discovery actions do not
implement live ship detection yet.

Sensors are planned to have two modes:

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

-   **Mk II** — Each archetype improves. DSC Mk II sees further (24 ly) with less
    survey penalty (1.6x instead of 2.0x). ACU Mk II gains moderate range (8 ly)
    while keeping its precision edge. The identities persist; the weaknesses soften.
-   **Mk III** — Endgame sensors. A DSC Mk III has extreme range with reasonable
    survey speed. An ACU Mk III is competitive in range while remaining surgical.
    The gap between archetypes narrows but never closes — the tradeoff always
    matters.

**New archetypes at higher marks:**

-   **MIL (Military Detection Array)** — Appears at Mk II. Optimized for ship
    detection and tracking, not exploration. Short range for route scanning, but
    identifies ship types, loadouts, and heading at distance. The combat pilot's
    sensor.
-   **Science arrays** — Anomaly analysis, research bonuses, unknown signal
    decryption. The surveyor who wants to understand, not just catalog.

### Crossover Sensors

Manufacturers from other domains build sensors that reflect their home expertise:

-   An Epoch sensor that draws from core life instead of power — scan endlessly if
    you're willing to burn the core
-   A DSC shield that boosts passive sensor range while active — the defense company
    that couldn't stop thinking about distance
-   See `manufacturers.md` for the full crossover concept

### Specialized Arrays

Beyond the founding manufacturers:

-   **Mining sensors** — Bonus to resource detection and composition analysis
-   **Combat sensors** — Tracking, targeting, signature analysis
-   **Science sensors** — Anomaly analysis, research bonuses
