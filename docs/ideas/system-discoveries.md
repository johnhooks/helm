# System Discoveries: Surveys, Resources, and Wrecks

Give pilots something to find and use after reaching a system. Start with surveys
and a table of known discoveries. A system map can later display the same records
if spatial interaction becomes useful.

The [first playable version](../../.plans/system-discoveries.md) had one ore
pocket and one wreck per system. It stored observations as historical snapshots.
The [system-scanning design](../system-scanning.md) describes the current rules.
[SCAN-10](../../.plans/tasks/scan-10-fix-focused-scan-progression.md) tracks
the combined System Scan and its remaining verification.

## Continuing discovery in an old system

Resource and salvage searches should keep offering new finds for as long
as pilots explore. Individual deposits can run dry and wrecks can be stripped.
Structural surveys still finish when the pilot has charted the system.

### Arriving on day 100

Mira has found 50 deposits in Sol. Miners have emptied 45. Elias arrives
for the first time. He sees no deposits until his own scan succeeds.

1. Elias discovers one of the five deposits that still contain ore. He
   spends no scan cycles working through the 45 empty ones.
2. His next find could be a new deposit, number 51. Only Elias knows
   about it. Mira can discover it independently while it has ore left.
3. Both pilots now know the deposit. When Mira mines 30 of its 100 units,
   both can see 70 remaining, even if Elias has left Sol.
4. Once empty, the deposit remains in both pilots' records with zero
   remaining. A third pilot's search skips it. If every known deposit is
   empty, the next successful search can still uncover a new one.

The order is illustrative. Elias starts with his own scan effort and power
costs. The age of the system and the number of exhausted deposits should
never determine how much work he needs for his first useful find.

### What a pilot can see

Discovery stays private to the pilot and is shared across their ships.
Once discovered, show the current remaining quantity in the Bridge and
through `helm/system-discoveries` over MCP. Keep the original observation
and discovery time intact. A pilot can infer that someone mined the deposit
from a falling quantity. Do not disclose who took it, their ship or their
action history. Unknown deposits, their counts and future finds stay hidden.

Show the current amount on each authorized read without requiring another
scan. How an open view receives updates and whether a discovered wreck
should expose its remaining inventory are separate design questions.

### How a search could work

Keep three kinds of progress separate.

| State             | What it tracks                                                                 |
| ----------------- | ------------------------------------------------------------------------------ |
| System generation | The next unused identity for each kind of find in a system                     |
| Shared supply     | Actual deposits and wrecks, their remaining contents and their exhausted state |
| Pilot knowledge   | Work per system and focus, discovered identities and first observations        |

At a successful discovery checkpoint, choose between an active object
unknown to this pilot and a new object. Exclude depleted deposits and
stripped wrecks before selection. Look up active candidates directly so
the search need not replay the system's history. A pilot's discovery count
cannot serve as an index into the world's sequence.

One option is to derive each new object's contents from the Origin seed,
system ID, focus, generation version and next index. Allocate that index
only when creating a shared object. Commit the allocation, object and first
discovery together. Empty scans and rediscoveries leave the index alone.
Recheck availability under the system lock so concurrent extraction or a
retried checkpoint cannot create duplicate supply.

### Balance and playtesting

Try weighting existing finds more heavily when plenty of unknown active
objects are available. Sparse systems might sustain 2–4 active deposits,
ordinary systems 5–10, rich systems 15–30 and exceptional ones 30–50.
These are playtest examples, not caps or regeneration targets. Vary the
resource mix, deposit size and search effort independently. A deep search
can still find ordinary iron.

Compare a new arrival and a returning specialist in fresh and heavily
mined systems. Measure time and energy per useful find, material entering
the economy per pilot-hour and the effect of adding more pilots. Check
whether rising power draw eventually makes further finds impractical.
Test whether stopping, changing ships or adding pilots can bypass scarcity.

## The Experience

A pilot arrives, surveys the major bodies, and continues searching for worthwhile
opportunities. Some systems offer a great deal; others offer little. Finding a
resource deposit provides a reason to stay and mine. A wreck might offer equipment
or a lead worth investigating.

Surveying can work like peeling an onion. The first layer records planets, belts,
and other substantial features. Deeper searches uncover points of interest.
Structural cataloguing should be relatively predictable, with more bodies requiring
more work. Deeper searches can have uneven returns and different discovery rules.

System complexity and opportunity are separate characteristics. A crowded system
need not have excellent salvage. A sparse system could contain a valuable wreck.
Resource pockets and stashes need not belong to asteroid belts.

One System Scan advances both resource and salvage searches. Each retains
its own progress across actions.

## World Contents, Knowledge, and Change

Keep three things distinct:

| Concept           | Example                                                  |
| ----------------- | -------------------------------------------------------- |
| Starting contents | A fixed seed describes an iron deposit or an old wreck   |
| Player knowledge  | A pilot found it and recorded an observation yesterday   |
| Shared changes    | Someone extracted material or removed a surviving module |

A fixed system seed can derive independent streams for structure, resources, and
historical points of interest. Creating a new deposit leaves the seed and
previously generated objects unchanged. Keep undiscovered contents server-side.

Give generated objects stable identities under a pinned generation version.
Materialize persistent records when their gameplay needs them. Repeated scans by
different players must resolve to the same shared object, not create new supplies.
Regeneration must not restore consumed rewards.

Two pilots may independently discover the same thing without either claiming it.
For known deposits, return the shared remaining quantity alongside each pilot's
private discovery record.

## Separate Models With Common Discovery Records

Keep the existing object concepts separate where their behavior differs:

-   Stars and planets retain their own catalog and body models.
-   Belts describe generated structure; resource deposits track extractable pools.
-   Stations retain their infrastructure, ownership, and service rules.
-   Ships retain their identity, operational state, cargo, and fitted components.
-   Anomalies can have investigation-specific data when those mechanics are defined.

`helm_celestials` currently links navigation nodes to star, station, and anomaly
posts. Navigation and multi-star grouping already use it. Keep that narrow role
unless a concrete feature requires changing it. This idea does not adopt the
previous suggestion of a universal celestial object/state table.

A common player-discovery record can reference an object type and stable object
identity, with typed observations and discovery timestamps. A single discoveries
table and interface do not require all world objects to share one storage schema.

For the first survey-and-mining slice, the expected data responsibilities are:

| Responsibility                           | Possible storage                                                                        |
| ---------------------------------------- | --------------------------------------------------------------------------------------- |
| Player/system visits and survey progress | Player/system records if the survey model needs retained progress                       |
| Individual player/object observations    | A player-discovery table, distinct from the older ship-based `helm_discoveries` records |
| Shared resource pools and consumption    | Resource-deposit records with an explicit quantity model                                |

These are proposed responsibilities, not approved table definitions. Derive system
profiles from seeds where practical. Persist configuration, overrides, or generation
versions where their stability requires it. Add specialized storage when the object
behavior needs it rather than creating a table for every proposed discovery now.

## Resource Meaning

Define the numbers before tuning them:

-   **Composition** determines which resources occur.
-   **Occurrence** determines how frequently deposits or pockets appear.
-   **Initial reserves** describe extractable units at the start.
-   **Richness** controls extraction productivity for a given amount of work.
-   **Remaining reserves** reflect shared consumption.

A rare resource can have a rich local deposit. A large reserve can still be slow
to extract. Existing small generated resource values do not yet define all of
these concepts.

Belts, individual deposits, and cargo stashes can have different consumption
policies. Older economy notes propose belts with diminishing returns that never
fully exhaust. Finite deposits and completely recoverable stashes are also useful.
Resolve those policies explicitly; a belt remains a landmark even after its
resources become poor.

## Wrecks as Ships That Remain in the World

A promising direction is to represent a wreck using an actual ship record that
remains at its location with surviving cargo and components. This can cover both
seeded historical wrecks and ships lost during gameplay.

A generated wreck could be materialized as an unowned ship with a reproducible
loadout and damage. A player ship destroyed in PvP could remain the same ship,
with the same identity and whatever survived. Discovery records would reference
the ship, without needing a second generic world object to duplicate it.

This connects exploration to actual events. A salvager might recover a module
that another pilot bought, used, damaged, and eventually lost. Its product version,
usage, remaining life, and condition can matter after recovery.

### Ownership and Condition

An absent user ID should not be the whole definition of a wreck. Ownership,
operability, abandonment, and destruction describe different things:

| Situation                               | Possible interpretation                          |
| --------------------------------------- | ------------------------------------------------ |
| Destroyed hull with surviving equipment | Wreck eligible for a defined salvage process     |
| Intact ship deliberately abandoned      | Potential recovery or claim opportunity          |
| Disabled ship that still has an owner   | A ship in trouble, with salvage rights undecided |
| Generated historical derelict           | Unowned ship with authored or seeded condition   |

Ownership may become empty for an abandoned or generated wreck. Preserve previous
ownership and provenance where relevant. Decide whether destruction clears current
ownership and what legal or gameplay rights a former owner retains.

An exhausted capacitor, a pilot logging out, or a failed scan must not automatically
make a ship abandoned or available for salvage. Core depletion, hull destruction,
and deliberate abandonment need explicit transition rules.

The current production ship identity exposes an integer owner through WordPress
post authorship. It does not yet define an explicit ownership-independent wreck
lifecycle. Using unowned ships requires reviewing lookup, permissions, operational
validation, and background action behavior rather than only setting the author
field to zero.

### Salvage Real Components

Keep recoverable equipment as existing inventory instances. Successful salvage
moves an instance or cargo quantity to the salvager and updates its ownership and
location as appropriate. It must not duplicate the module or reset its condition,
usage, remaining life, or provenance.

Decide which components survive destruction, whether salvage damages them, and
what remains after a wreck is stripped. Recovery of individual modules and claiming
or restoring an entire ship can be different future actions.

Inspecting or salvaging a partial loadout must not manufacture default replacement
components. Wrecks can have missing slots and should not be processed as ordinary
operational ships merely because they share the ship model. Ongoing work and ship
selection need to respect the lifecycle transition.

These are design constraints for later salvage work, not implemented PvP destruction
or abandonment semantics.

## Alien Ships and Recoverable Hulls

The world can contain ship frames and component families that players cannot yet
operate. Finding or recovering a hull does not automatically make it player-usable.
A ship's existence, its ability to operate under NPC control, and a player's ability
to restore and pilot it are separate questions.

An alien wreck could become a longer-term restoration project. A pilot discovers
an unfamiliar hull, studies its systems, recovers compatible parts from other
wrecks, and eventually assembles an operable ship. Individual components, cargo,
or data can provide useful rewards before whole-ship restoration becomes possible.

Potential requirements include a compatible core, drive, navigation and control
systems; enough surviving or repaired structure; and knowledge of how to operate
and maintain the technology. Decide which requirements matter before defining
slots or inventing a complete research tree. Mastery might involve analysis,
experience with recovered equipment, or particular discoveries; its representation
and whether knowledge belongs to a pilot or can be shared remain open.

Keep component compatibility separate from whole-hull operability. Existing
[Others technology ideas](../others.md#alien-technology) allow alien components in
Pioneer frames with universal slots. That can coexist with alien hulls needing
specific component families or interfaces. Avoid assuming that either every alien
part fits every hull or that all alien equipment requires the same unlock.

This provides a possible exploration payoff beyond selling salvage. A pilot might
leave a valuable hull intact while searching for a missing compatible component.
Whether they can secure it, move it, claim it, or lose it to another salvager needs
an explicit ownership and recovery design.

Treat player-inaccessible frames as real game objects with consistent state and
inventory, rather than decorative loot descriptions. Their catalogue availability
and restoration rules can change later without replacing the original wreck or
resetting the history of its components. This remains future progression beyond
the first survey-and-mining slice.

## Concurrent Discovery and Extraction

Two pilots can discover the same object. Storage uniqueness prevents duplicate
observations for the same player and object. Neither finding a wreck nor starting
a scan reserves its contents.

Extraction or recovery atomically verifies availability and transfers only what
remains. Two salvagers cannot both receive the same component; two miners cannot
both extract the final units. Retried action resolution cannot repeat costs or
rewards. A historical wreck or depleted deposit must not respawn its contents on
another player's scan.

Even a current quantity can change before extraction. Recheck shared stock
when the mining cycle resolves.

## Search Focus and Live Contacts

The [scan lineup](../system-scanning.md#in-system-scan-lineup)
keeps a finite System Survey, a continuous System Scan and an active Ship Scan
for PvP. A single exploration sweep can advance several procedural searches.
The sensor and environment affect each search independently. Each sweep
incurs one power charge. The active Ship Scan is a separate proposal.

Ship contacts come from live state and emissions under the DSP design. They are
timestamped detections that can become stale. An operational ship contact, a
wreck discovery, and knowledge of a resource deposit have different lifetimes.
Sharing a ship representation for wrecks does not make moving PvP targets part of
the fixed system seed.

## First Slice and Open Decisions

Build survey, discover one resource deposit, and mine it. Present knowledge in a
table accessible from the star map. Keep a separate system map optional. Salvage
and PvP can build on this foundation without becoming prerequisites for mining.

Resolve the following before implementing the corresponding mechanics:

1. The first discovery types, resource, unit, and quantity model.
2. Structural survey effort, deeper-search eligibility, and retained progress.
3. The shared depletion policy for belts, deposits, and stashes.
4. The stable reference used by player discoveries across distinct object models.
5. The explicit ship lifecycle and ownership rules for wrecks and abandonment.
6. Component survival, salvage rights, and whether whole-ship recovery is allowed.
7. Alien hull compatibility, restoration requirements, and how operational knowledge
   is acquired or shared.

Keep these choices visible so tentative ideas do not become accidental requirements
through schema or interface work.

## Current prototype

System Survey charts structure. System Scan searches for deposits and
wrecks simultaneously. VRS leads broad surveying, DSC favors resources
and ACU favors wrecks. A pilot can start either action immediately.
Stopping or losing power retains progress. Each further find takes
additional study. Mining and salvage are separate operations.

Ship Scan and passive listening remain future PvP mechanics. A configurable
low-power cutoff could let a pilot reserve power for travel. There is no
cutoff or automatic restart in the initial rules. See
[system scanning](../system-scanning.md) for the current equations.
