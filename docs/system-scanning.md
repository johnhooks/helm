# System scanning and discoveries

System scanning gives pilots reasons to stay, investigate, and return after
finding a route to a star. Known discoveries open in a modal from the star map or
a survey action. System records present known bodies as glyphs,
with compact recovery entries for resources and wrecks.

This document defines the system scanning direction. The current implementation uses
one multiphase `survey` ship action with survey, resources and salvage focuses.
Mining and salvage recovery run as separate continuous actions with short prototype
cycles; day-scale extraction, broader content and PvP detection are still deferred. See the
[system discoveries plan](../.plans/system-discoveries.md) for implementation history.

The [continuing discovery proposal](ideas/system-discoveries.md#continuing-discovery-in-an-old-system)
and [SCAN-10](../.plans/tasks/scan-10-fix-focused-scan-progression.md) describe
the next iteration. Live quantities for known deposits and continued generation
of new finds are proposed changes.
See [focused search progression](#focused-search-progression) for the
rules selected for the first playtest.

## Sensor roles and scan focuses

| Sensor   | Survey work/hour | Resource work/hour | Salvage work/hour | Base system draw |
| -------- | ---------------: | -----------------: | ----------------: | ---------------: |
| VRS Mk I |          **1.3** |                1.0 |               1.0 |          10 MJ/h |
| DSC Mk I |              1.0 |            **1.4** |               0.7 |          10 MJ/h |
| ACU Mk I |              0.9 |                0.7 |           **1.5** |          16 MJ/h |

Rates are reference study hours per operating hour before core output. These are
starting balance values, not promises of finalized pacing. All modules can use all
focuses. VRS leads broad surveys, DSC supports the miner/explorer through routes
and resources, and ACU resolves wrecks and detailed contacts quickly. ACU's faster
salvage search trades against higher draw; fastest need not mean cheapest.

Focus is a parameter of the existing `survey` action, not three duplicate action
types. `survey` catalogs planets and belts and finishes when that structure is charted.
`resources` searches deposits directly; `salvage` searches wrecks directly.
The star menu initially offers System Scan, then replaces it with resource and salvage
scan drafts when the pilot has charted the system. Focused actions remain independently
usable through the API; this menu progression adds no new backend prerequisite.
Leads granting search bonuses and detailed examination are future extensions.
Recovery requires a known target and remains a separate action.

Work persists per player, system and focus, shared across that player's ships.
Switching focus does not transfer work between specialties. Discoveries themselves
are shared across focuses, so finding a wreck again cannot create another reward.

The action commits every 300 seconds. Empty checkpoints add no discovery records.
The structural survey fulfills when all generated planets and belts are known to
that pilot. An empty system still needs a committed scan checkpoint. Focused searches
continue until stopped or depleted, even when current content has all been found. Stop retains the
committed work and discoveries; the unfinished interval is neither charged nor
credited, matching the route scan's checkpoint contract.

```text
work/hour = sensor focus rate × core output
power/hour = sensor system draw × core output² × 2^(retained focus work / 24)
energy change = (recharge/hour − scheduled power/hour) × elapsed hours
```

Core output includes operating mode. The interval's work rate, draw, recharge and
starting energy are committed until its checkpoint; the next interval uses the
current configuration. Processing late uses logical checkpoint times. Exhaustion
credits only the sustainable fraction of the final interval and permits idle
recharge after that logical stopping time. Restarting does not reset depth costs.

A first structural object requires one study hour, then 0.25 hours per object.
The initial resource pocket requires two resource study hours; the initial wreck
requires three salvage study hours. Structural surveys do not discover those targets. These deterministic thresholds make module comparisons reproducible.
Harder deposits and variable rarity are subsequent content work; the initial
catalog still supplies one pocket and one wreck per system. Continued scanning
cannot generate replacement rewards. The UI shows study, draw and actual findings,
not a hidden inventory of future discoveries or a fictitious completion time.

### Future ship detection and PvP

ACU should excel at active in-system ship search and resolving targeting detail.
Active scanning emits a detectable signature: effective searching creates exposure.
DSC should support passive listening and tracking emissions over time, trading
speed and certainty for discretion. VRS provides balanced awareness. A future
passive specialist may outperform DSC at listening while sacrificing exploration.

Active detection, passive sensitivity and emitted signature are separate future
capabilities. They are not inferred from resource/salvage rates. PvP searches live
ship state, not the seeded discovery catalog. See [DSP](dev/dsp.md).

## The gameplay loop

Arrive, survey the system, discover an opportunity, and act on it. Start with a
resource deposit that can be mined. Record planets and other major bodies even
before they have detailed gameplay attached to them.

Discovery should have value beyond revealing another map marker. A finding might
provide mineable material, recoverable equipment, useful information, or a reason
to investigate further. Finding something does not claim it or guarantee that its
rewards will still be available when the pilot returns.

## Three kinds of state

| State             | Meaning                                                                     | Ownership         |
| ----------------- | --------------------------------------------------------------------------- | ----------------- |
| Starting contents | What exists initially, reproduced from a fixed seed                         | Shared world      |
| Discovery records | What a player found, what they learned, and when they observed it           | Individual player |
| World changes     | Resources extracted, equipment recovered, infrastructure built or destroyed | Shared world      |

Two players can discover the same object independently. Their knowledge remains
separate, but their actions affect the same underlying object. The prototype
returns the observation saved at discovery time.

Keep discoveries across a player's ships. Scope reads and writes on the server;
hiding an entry in the interface is not an access boundary. Public astronomical
catalog information remains distinct from private scan findings.

## Content layers

Determine the broad categories up front so the generator can grow coherently.
These are content layers, not a requirement for four separate scan actions or
four serial processing phases.

| Layer                | Possible contents                                                               | What gives systems variety                                     |
| -------------------- | ------------------------------------------------------------------------------- | -------------------------------------------------------------- |
| System structure     | Planets, moons, asteroid belts, substantial gas clouds                          | Number and arrangement of major bodies                         |
| Natural resources    | Deposits, concentrated resource pockets, collectible gases and ices             | Composition, occurrence, reserves, and extraction productivity |
| Evidence of activity | Wrecks, cargo stashes, probes, abandoned facilities, alien infrastructure       | The system's history and later activity                        |
| Unusual phenomena    | Unexplained signals, artifacts, spatial disturbances, unusual energy signatures | Sparse opportunities for investigation and mystery             |

A resource pocket can be a point of interest without belonging to a belt. A large
gas cloud could be part of the system's structure, while a small concentrated
pocket could require deeper searching. The initial catalog should define those
cases explicitly.

### Structure first, then points of interest

Think of surveying as peeling an onion. The first pass identifies major bodies
and records their basic arrangement. Continued searching uncovers less obvious
opportunities within the system.

The initial structural survey should be relatively predictable. A starting model
is linear survey effort, with more planets and belts requiring more cataloguing
work. Finding a planet at this level means learning that it exists and where it
orbits. Detailed planetary analysis can remain a separate activity.

Deeper searches should have uneven returns. Some systems have several worthwhile
points of interest; others have little to offer. More planets do not necessarily
mean more hidden rewards. Keep two characteristics distinct:

-   **System complexity** determines how much work the structural survey requires.
-   **System character** influences the kinds and abundance of opportunities.

For example, a sparse system might contain an excellent wreck. A crowded system
might offer little beyond its major bodies. A resource-rich system might contain
concentrated deposits, lost cargo, or abandoned extraction equipment.

The exact transition remains open. Decide whether all major bodies must be
catalogued before points of interest can appear, or whether that is the usual
progression with occasional earlier finds. Likewise, decide whether a survey can
ever declare a system thoroughly searched or only reach diminishing returns.

## Resources and abundance

Abundance needs explicit meanings before we tune it. The generator currently
uses small resource values described as richness or deposit size. Those values
are not yet a complete reserves-and-extraction model.

| Metric             | Meaning                                                 |
| ------------------ | ------------------------------------------------------- |
| Composition        | Which resources can occur in this system or object      |
| Occurrence         | How frequently deposits or pockets appear               |
| Initial reserves   | How many extractable units a pool starts with           |
| Richness           | How productive extraction is for a given amount of work |
| Remaining reserves | Shared state after resources have been extracted        |

Global resource rarity, local richness, and total reserves serve different
purposes. A globally rare resource could have a particularly rich deposit in one
system. A common resource could occur in a large but slow-to-extract deposit.

Define a reproducible resource profile for a system and use local body or deposit
conditions to shape individual findings. This should make systems recognizable
without giving every object the same resources. Decide the profile's actual
fields and weights before implementing a broad abundance model.

The existing catalog includes ores, gases, ices, organics, and crystals. See
[economy resources](economy-resources.md) for resource families and mining ideas.
For the first playable slice, select one resource and a concrete unit and quantity
model. A full refining, manufacturing, and trading economy is not required.

### Consumption policies

The seed describes starting conditions. It must never restore extracted resources
when someone scans or regenerates a system again.

Different object types may have different consumption rules:

-   A cargo stash or equipment cache can be completely recovered and disappear
    from the pool of available rewards.
-   A wreck can remain a known location after its useful salvage has been removed.
-   An asteroid belt remains a structural landmark after its deposits become poor.

The older economy design proposes belts with diminishing yields that never fully
exhaust. Recent discovery examples use finite, exhaustible deposits. Resolve how
those policies fit together before implementing shared resource quantities. Do not
silently apply one depletion rule to every kind of object.

## Wrecks, infrastructure, and anomalies

These are candidate discoveries to organize, not a commitment to implement every
category in the first release.

| Candidate                         | Possible information or payoff                                    |
| --------------------------------- | ----------------------------------------------------------------- |
| Resource pocket or drifting stash | A concentrated resource opportunity outside the main belts        |
| Wreck or debris field             | Recoverable materials, equipment, or evidence of an earlier event |
| Abandoned probe or facility       | Data, salvage, or a lead to another discovery                     |
| Alien wreck or mining platform    | Unfamiliar components, materials, and clues about the Others      |
| Unexplained signal                | A source to investigate or information to decode                  |
| Artifact or ancient structure     | Research material, unusual equipment, or a piece of history       |
| Spatial or energy disturbance     | An investigation opportunity, hazard, or unusual resource source  |

See [the Others](others.md) for existing ideas about unexplained extraction,
alien wreckage, mining platforms, and activity in resource-rich systems. These
are longer-term possibilities, not prerequisites for mining the first deposit.

Distinguish seeded historical objects from things created by gameplay. An old
abandoned wreck may be part of starting contents. A ship destroyed during play
creates a new wreck through a world event. Existing, constructed, or active
stations need authoritative world records and their own service or ownership
rules. A discovery does not manufacture an active station.

Black holes and other unusual stellar objects belong in the astronomical design
as major system features or companions. Decide which are catalog knowledge and
which exploration may reveal. They are not ordinary consumable loot. Existing
ideas are in [astronomy](astronomy.md), including debris fields, outer icy belts,
and black-hole hazards.

## Seeds and stable identities

Use a fixed system seed for starting contents. Separate derived random streams
can generate structure, resources, and historical points of interest, so adding a
new category need not reshuffle existing objects.

```text
System seed
├── Structure
├── Resources
└── Historical points of interest
```

Each object needs a stable identity within its system and generation version.
Keep seeds and undiscovered candidates on the server. Scanning reveals selected
records; it does not send the hidden catalog to the browser.

The prototype scans a fixed list of candidates. The proposed model keeps
the system seed fixed and gives new finds stable identities as they appear.
Pilots accumulate work independently. A new arrival can discover an existing
active object or uncover a new one without replaying depleted finds.

Preserve world changes separately from generation. Algorithm changes must not
accidentally resurrect consumed rewards or invalidate existing discoveries.
Replenishment, new arrivals, and temporary events need explicit rules later.

## Focused search progression

[SCAN-13](../.plans/tasks/scan-13-define-focused-search-progression.md)
selects the following rules for implementation and playtesting. The current
game still has one deposit and one wreck per system. These changes apply
only to resource and salvage searches. Structural surveys still complete
and route scans keep their existing rules.

### Earn the next find

Each five-minute checkpoint adds work at the sensor's focus rate times
core output. The pilot keeps total study and the next discovery threshold
per system and focus. Crossing that threshold earns one useful find.
Between finds, every powered interval brings the pilot closer.

Use a bounded, seeded interval. A fixed interval makes every return
predictable. Independent rolls each checkpoint allow arbitrarily long dry
spells. A seeded interval gives varied pacing while keeping a limit on
the effort needed for another opportunity.

| Provisional input | First playtest |
| --- | --- |
| Base effort | 2 study hours for resources, 3 for salvage |
| System richness | 0.75 sparse, 1 ordinary, 1.25 rich, fixed per system and focus |
| First interval factor | 1 |
| Later interval factor | 1, 1.5 or 2 with equal weight |

Divide base effort by richness and multiply by the interval factor.
After a find, add the next interval to the **previous threshold** so
excess work carries forward. Keep the pilot's find count separate from
the world's generation index. Derive the interval and selection draws
independently from the versioned seed, system, focus, pilot and opportunity
number. Changing ships, restarting or retrying gives no new draw.
Keep future thresholds and selection draws on the server.

For example, with a second factor of 1.5, a VRS Mk I at normal Epoch-S
output reaches the first and second deposits at 2h and 5h in an ordinary
system. In a rich system the same checkpoints fall at 1h 40m and 4h.
A DSC Mk I in the ordinary system reaches them at 1h 30m and 3h 35m.
Times round up to the next checkpoint. Richness affects search frequency.
Composition, quantity and equipment quality can vary independently.

### Choose what the pilot finds

At the earned checkpoint, consider active objects of this focus that
the pilot has yet to discover. A partially mined deposit or a wreck with
recoverable equipment still qualifies. Give each eligible object one equal
chance alongside one chance to generate a new object. With U eligible
objects the probability of creating new supply is 1 / (U + 1).

| World at the checkpoint | Outcome |
| --- | --- |
| Fresh system | Generate the first object. |
| Pilot knows every active object | Generate another object. A known find cannot pay out again as a discovery. |
| New pilot on day 100, 45 of 50 deposits exhausted | Five existing options and one new option. The 45 empty deposits cost no work. |
| Every deposit depleted or every wreck stripped | Generate a new object for the selected focus. Old stock stays exhausted. |

Always creating supply would give every new pilot a fresh reward. Always
reusing active supply would force a new arrival through every partly mined
deposit. The weighted choice lets pilots compete for existing finds while
keeping new discoveries possible. A deposit with one unit left currently
gets the same weight as a full one. Check that tradeoff in SCAN-20.

Use a stable order for eligible objects under the system lock. Recheck
availability when committing the find. A prior extraction can change the
eligible set, never the work owed. Only creating a new object allocates
a world identity. Record the private discovery, any new supply, work,
power and action result atomically. A rolled-back attempt earns nothing
twice. Finding an object grants knowledge. Recovery still requires a
separate action and competes for shared contents.

### Keep long searches affordable

Keep the current depth penalty up to 24 study hours. Then hold the draw
at twice the configured starting rate. Restarting preserves depth.

```text
draw in MJ/h = base sensor draw × output² × 2^(min(total study, 24) / 24)
```

For VRS Mk I, Epoch-S, normal mode, 100 MJ and 10 MJ/h recharge, the
following are hours of powered search from a full charge. Each column
starts at the stated study depth. The model recalculates draw at each
checkpoint and credits only the powered part of the last interval.

| Rule | Fresh | 24 study hours | 72 study hours | 120 study hours |
| --- | ---: | ---: | ---: | ---: |
| Current exponential draw | 23.41 | 8.01 | 1.40 | 0.32 |
| Flat starting draw | Sustained | Sustained | Sustained | Sustained |
| Proposed cap at twice starting draw | 23.41 | 10.00 | 10.00 | 10.00 |

Flat draw exactly matches this ship's recharge. The cap keeps the first
power failure and makes later searches viable. At depth the scanner uses
20 MJ/h, so the battery loses 10 MJ/h. In this example the pilot can
keep finding deposits over multiple charges.

### A search across charges

Use the ordinary system and VRS configuration above. For this worked
example fix every later interval factor at 1.5. Thresholds are 2, 5, 8
and so on. These are controlled inputs for checking the arithmetic.

| Checkpoint | Result |
| --- | --- |
| 5 minutes | 0.0833 study hours, no find, no new supply. |
| 2 hours | First find, 99.44 MJ left. |
| 5 hours | Second find, 96.27 MJ left. |
| 23h 25m checkpoint | Power failed partway through the interval. Eight finds, 23.4054 study hours retained, next threshold 26. |
| Full recharge, then 2h 40m scanning | Ninth find at 26.0720 total study hours. The extra 0.0720 counts toward 29. |
| Later full charge starting at 72 study hours | The 25th find arrives two hours later at 74, with 80 MJ remaining. |

Manual stop preserves completed checkpoints and discards the unfinished
interval. Power failure credits the affordable fraction, including any
threshold crossed. Use the committed interval's rates even if processing
runs late. Apply new equipment or power settings to future intervals.
Switching focus parks the old progress. Another ship owned by the pilot
continues that same focus under the same system lock.

All interval factors, richness values, selection weights and the power
cap are provisional. [SCAN-20](../.plans/tasks/scan-20-balance-continued-system-searches.md)
will compare actual yields, energy costs and supply across populations.

## Private observations and concurrency

The prototype records what a pilot learned and when they learned it.
The proposed rule keeps that history and adds the current shared quantity
when a pilot reads a known deposit, even after departure. If one pilot
mines 30 of 100 units, every pilot who discovered it can see 70 remaining.
The miner's identity stays private. Pilots who never discovered the deposit
cannot read it or learn about it through an aggregate count.

Concurrent scanning does not create an exclusive claim:

-   Different players can independently discover the same object.
-   A unique player/object constraint prevents duplicate discovery records for one
    player, including concurrent scans by that player's ships.
-   Check candidate availability consistently when committing a discovery. If
    consumption wins that ordering, do not reveal an exhausted reward as available.
-   A discovery committed before exhaustion remains a valid observation, without
    guaranteeing later extraction.
-   Mining and salvage atomically update shared availability and award only what
    was actually taken. Two ships cannot both receive the final units or component.
-   Action retries cannot repeat discoveries, charges, or rewards.

Exact storage schemas remain an implementation decision. The older proposal of
separate system-scan and planet-scan pivot tables is not sufficient by itself for
object-level observations and shared consumption.

## Initial interface

Keep the star map as the primary navigation view. Open known system discoveries
from the system's context menu, and run work through the existing ship action
cards. The initial table established which observations and recovery controls we
needed. The current view replaces structural rows with an ordered diagram
of known planets and belts. Hover or keyboard focus opens a compact LCARS
observation popover that dismisses when leaving the body and popover. Reuse the
existing planet glyphs with a compressed size range and cropped primary-star arc. This is an overview,
not a map of actual positions or distances to scale.

When opened from a scan action, use that action's recorded discovery keys to mark
its findings while retaining older known bodies. Opening from the context menu
shows accumulated knowledge without scan-specific markers. Deposits and wrecks
remain compact points of interest with their existing Mine and Salvage controls.

Planet glyphs support physical rings. The catalog records Saturn's rings and
passes that property into discoveries. Only ringed bodies use the existing tight
ring treatment. Use a compact strip that wraps into rows, with diamond symbols for belts. Mark a scan's new
findings through label color matching the scan theme; do not add dots or outlines.

Show only implemented follow-up controls. Keep private records outside the public
star cache. Presentation must not generate or expose undiscovered bodies.

## Later possibilities

-   **Naming proposals.** A detailed scan could earn the opportunity to suggest a
    planet name. Stable designations identify bodies beforehand. Naming authority,
    competing proposals, and moderation remain undecided.
-   **Discovery credit.** Recognize first surveyors or discoverers without revealing
    another player's private findings prematurely. Credit is not resource ownership.
-   **Information trading.** Players may eventually share or sell recorded scan data.
    That transfers knowledge, not a claim on an object's remaining rewards.
-   **Further content.** Salvage, alien activity, detailed planetary work, unusual
    astronomy, and dynamic events can build on the discovery records.

## What exists today

The current generator produces planets, including confirmed catalog planets, and
asteroid belts deterministically. Resources are selected from type-specific pools
with rarity weights. Belt density influences generated resource values.

Resource enums and products define categories, rarity, volume, and baseline
properties. Wreck and anomaly types and data structures also exist. However, the
ordinary system generator explicitly leaves stations deliberately placed and
anomalies event-driven. Sol has authored contents. Generating seeded historical
points of interest would require a deliberate extension of those policies.

The broader [world generation document](generation.md) sketches generated
stations and anomalies and a resource-presence model. Those sketches do not fully
match the current code. Gas clouds have been discussed as resource sources but
have no implemented generation model.

### Presentation scope

The system-map viewport prototype has been removed. The existing star map remains
the navigation interface. Introduce private observations and any visit or survey
progress storage with the exploration actions that need them. A map and its
arrival-time planet snapshots are not prerequisites for the first gameplay loop.

## Decisions to settle first

1. Choose the first resource and discovery objects and the information each scan
   reveals.
2. Define resource units, occurrence, reserves, richness, and consumption policies.
3. Decide how structural survey work progresses and when deeper finds become
   eligible.
4. Choose the first points of interest that can exist, while keeping their later
   interaction mechanics out of the first mining loop.
5. Define an initial sensor timing and power model, including retained progress
   and discovery uncertainty.

Build survey, discover a deposit, and mine it before expanding every content
category into a complete subsystem.
