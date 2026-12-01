# System scanning and discoveries

System scanning gives pilots reasons to stay, investigate, and return after
finding a route to a star. The first interface is a table of known discoveries
opened from the star map. A separate system map is optional future presentation.

This document records the current design direction and unresolved choices. It
does not describe a completed survey, mining, or salvage implementation. See the
[system discoveries plan](../.plans/system-discoveries.md) for the draft tasks.
The [system discoveries idea](ideas/system-discoveries.md) explores separate object
models, private knowledge, shared resources, and wrecks represented by actual ships.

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
separate, but their actions affect the same underlying object. Reopening a saved
discovery does not automatically reveal what another player has since consumed.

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

An ordered list of candidates, filtered by player knowledge and current
availability, is a possible first selection mechanism. A scan must not advance a
shared seed or consume a global next-discovery cursor. Another pilot scanning the
system should not change which starting objects exist.

Preserve world changes separately from generation. Algorithm changes must not
accidentally resurrect consumed rewards or invalidate existing discoveries.
Replenishment, new arrivals, and temporary events need explicit rules later.

## Survey effort and selective searching

One option is accumulated survey effort. Scanning makes progress through a
system, with object visibility or detection difficulty determining when a finding
can be revealed. Sensor survey speed changes how quickly effort accumulates;
power draw determines how much searching a ship can sustain.

The exact mechanism remains open. We discussed reproducible per-player variation
in detection difficulty, growing discovery chances, and retaining effort between
attempts. None is a settled formula yet. Choose a small model against example
systems before adopting a full set of mechanics.

Eventually, pilots should be able to direct their search toward resources,
salvage, or unusual phenomena. A focus changes eligible candidates or search
effectiveness. It does not create different world contents. General surveying can
be the initial action, with explicit search intent leaving room for later choices.

Searching for an object and examining a known object are separate activities.
Decide how much a broad survey reveals about a belt or deposit, and whether another
scan is needed before mining it. Detailed planet scans may later reveal
composition, habitability, atmospheres, moons, and surface opportunities.

System-survey performance remains separate from route-scan range and work. ACU's
intended in-system strengths should have a role, with VRS and DSC retaining their
own uses. See [sensors](sensors.md) and [route scan work](dev/route-scan-work.md).
Do not automatically copy rising sweeps, retuning, or exponential route-scan power
costs into the system-survey model.

### Ship searches and PvP

Ship detection searches live state and emissions rather than fixed system
contents. Contacts describe an observation at a particular time. They can become
stale when a ship moves, stops transmitting, or changes activity.

Leave room for directed ship searches without treating a temporary contact as a
permanent discovery of another player's location. Active scanning can itself
produce detectable emissions. Follow the [DSP design](dev/dsp.md) and
[scanning design](scanning.md) when defining those mechanics.

## Private observations and concurrency

Discovery records capture what the player learned and when they learned it.
After departure, they can reopen those observations. Reading them does not grant
a fresh remote scan or automatically expose another player's extraction activity.

For example, two pilots may both find the same deposit. One observes 100 units,
then extracts 30. The other can subsequently observe 70 units. The first pilot's
older observation remains historical until updated through an appropriate action.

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
cards. A compact table can show:

| Discovery           | Recorded information             | Last observed | Follow-up                       |
| ------------------- | -------------------------------- | ------------- | ------------------------------- |
| Asteroid belt       | Metallic composition             | Yesterday     | Survey or mine when implemented |
| Resource pocket     | Iron-bearing, estimated reserves | Today         | Mine                            |
| Unidentified object | Artificial signature             | Today         | Investigate when implemented    |

Show only implemented follow-up controls. Keep private records outside the public
star cache. Reuse the same discoveries if a system map becomes useful later.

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
