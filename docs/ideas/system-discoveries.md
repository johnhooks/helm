# System Discoveries: Surveys, Resources, and Wrecks

Give pilots something to find and use after reaching a system. Start with surveys
and a table of known discoveries. A system map can later display the same records
if spatial interaction becomes useful.

This is an idea document, not a settled schema or an implementation specification.
The [system-scanning design](../system-scanning.md) describes the broader direction;
the [draft tasks](../../.plans/system-discoveries.md) organize the first slice.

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

Whether structural surveying must finish before any deeper discovery, whether
progress persists across actions, and whether a system can ever be declared fully
searched remain open. Avoid committing to the route-scan sweep mechanics by default.

## World Contents, Knowledge, and Change

Keep three things distinct:

| Concept           | Example                                                  |
| ----------------- | -------------------------------------------------------- |
| Starting contents | A fixed seed describes an iron deposit or an old wreck   |
| Player knowledge  | A pilot found it and recorded an observation yesterday   |
| Shared changes    | Someone extracted material or removed a surviving module |

A fixed system seed can derive independent streams for structure, resources, and
historical points of interest. Searching does not advance a shared world seed or
change which starting objects exist. Keep undiscovered contents server-side.

Give generated objects stable identities under a pinned generation version.
Materialize persistent records when their gameplay needs them. Repeated scans by
different players must resolve to the same shared object, not create new supplies.
Regeneration must not restore consumed rewards.

Player discoveries are private and shared across that player's ships. They record
what was learned and when, rather than providing a live remote view of the object.
Two pilots may independently discover the same thing without either claiming it.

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

Recorded observations can become stale. Recheck world state when acting, and
update the acting player's knowledge through that observation. Do not silently
publish another player's private activity to every previous discoverer.

## Search Focus and Live Contacts

Start with general surveying while leaving room to search specifically for
resources, salvage, unusual phenomena, or ships. A focus changes eligible findings
or search effectiveness, not world generation.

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

## Current direction: focused continuous scanning

Use one ship action with survey, resources and salvage focuses. VRS leads broad
surveying, DSC supports routes and resource searching, and ACU leads salvage and
later active PvP search. DSC may support passive PvP listening; a future passive
specialist can sacrifice exploration versatility for stronger listening.

All modules can use all focuses. A structural survey is not a prerequisite for
focused searches. Work builds over hours, survives stopping, and increases draw;
findings and work remain when the scan stops. Mining and salvage recovery are
separate operations. Active detection, passive sensitivity and emitted signature
remain independent future capabilities, rather than being inferred from ore or
salvage performance. Current equations and limits are in
[system scanning](../system-scanning.md).
