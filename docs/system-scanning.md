# System scanning and discoveries

System scanning gives pilots reasons to stay, investigate, and return after
finding a route to a star. Known discoveries open in a modal from the star map or
a survey action. System records present known bodies as glyphs,
with compact recovery entries for resources and wrecks.

## In-system scan lineup

| Pilot action  | Purpose                                     | Stops when                                    |
| ------------- | ------------------------------------------- | --------------------------------------------- |
| System Survey | Chart planets and belts                     | Charted, stopped by the pilot or out of power |
| System Scan   | Search for ore deposits and wrecks together | Stopped by the pilot or out of power          |

Both use the existing survey action. Route scans, mining and salvage recovery
are separate actions. [Ship Scan](../.plans/tasks/scan-27-prototype-receiver-side-ship-scans.md)
and passive detection remain proposals. The exploration scanner never checks
for other ships.

## Sensor roles and scan focuses

| Sensor   | Survey work/hour | Resource work/hour | Salvage work/hour | Base system draw |
| -------- | ---------------: | -----------------: | ----------------: | ---------------: |
| VRS Mk I |          **1.3** |                1.0 |               1.0 |          10 MJ/h |
| DSC Mk I |              1.0 |            **1.4** |               0.7 |          10 MJ/h |
| ACU Mk I |              0.9 |                0.7 |           **3.5** |          16 MJ/h |

The two actions use the same sensors. VRS charts fastest. DSC favors
deposits. ACU favors wrecks and draws more power. Changing sensors affects
future work rates. It cannot change the contents of a shared deposit or wreck.

The Bridge offers both actions at the current star until the pilot charts it.
After that it offers only System Scan. Use the same choices through REST or
the Abilities API with action type `survey` and `focus` set to `survey`
(default) or `system`. A survey is optional. A known target is required for
recovery.

If another ship advances your survey during confirmation, the Bridge
refreshes the estimates. The ship stays idle and spends no power. You can
confirm again if there are still bodies to chart.

One powered interval lasts five minutes. Only completed checkpoints count
when the pilot stops early. If the ship runs out of power mid-interval, both
searches earn the powered fraction. A find never stops the action. Recharging
does not automatically start another scan. A configurable reserve cutoff is a
future option. There is no safety reserve in this version.

```text
survey work/hour = survey rate × core output
survey draw = base sensor draw × output² × 2^(survey work / 24)

requested draw = base sensor draw × output² × depth multiplier^(min(scan depth, 24) / 24)
scan depth/hour = effective output
resource work/hour = resource rate × effective output
salvage work/hour = salvage rate × effective output

energy change = (recharge/hour − draw) × powered hours
```

Output includes operating mode. Normally the scan draws the requested
power and uses the full output. Epoch-E in Efficiency mode divides the
request by 2.5. If that still exceeds recharge, it draws exactly the
recharge rate and scales output by `sqrt(recharge / reduced request)`.
This keeps both searches running until the pilot stops or changes mode.
System Survey and route scans use their existing power rules.

The current interval uses its committed
rates, draw, recharge and starting energy. Changes take effect at the next
checkpoint. Late processing credits idle recharge after the logical stop.
The pilot retains depth and search work in each system across power
failures and manual stops. A new action lists only its own findings.

The first structural object requires one survey study hour. Each subsequent
object costs another quarter hour. An empty system requires one checkpoint.
System Scan advances two independent searches with one draw. The first
deposit and wreck in an ordinary system need two and eighteen study hours
respectively. See [progression](#focused-search-progression) for later finds.

### Future ship detection and PvP

Ship Scan is the [active search called PNP](scanning.md#pnp-scan-player-to-player)
in the detection design. ACU should resolve active returns quickly. DSC should
pick up faint emissions over time. VRS should balance the two. Tune active
detection, passive sensitivity and emitted signature independently of the
resource and salvage rates.

For example, a pilot listening near a belt might hear intermittent industrial
activity. A broad active sweep could miss the masked miner while giving the
miner an early warning. The hunter must decide whether to keep listening,
investigate that belt or move on. Finding the miner grants no knowledge of
the deposit. Likewise, discovering the deposit reveals no miner.

Use the [DSP model](dev/dsp.md) to evaluate signals during the time the ships
could observe each other. A contact belongs to the observing ship and records
when it was observed, what it sounded like and how confident the sensor was.
When the source goes quiet, the last observation ages. It cannot establish
current presence or reveal a departure. A scan of an empty system can keep
missing forever. Never generate a ship to satisfy a progress threshold.

## The gameplay loop

On arrival you can chart the system, start searching immediately or recover
a known find. Opening **System records** from an older Timeline entry shows
the scanned system and highlights that scan's finds. Your saved readings travel
with you. Return to the system to mine or salvage.

Discovery grants knowledge. Another pilot can take the last ore or module
before you arrive. If every known site is empty, another scan can still
uncover new sites.

## Three kinds of state

| State             | Meaning                                                                     | Ownership         |
| ----------------- | --------------------------------------------------------------------------- | ----------------- |
| Starting contents | What exists initially, reproduced from a fixed seed                         | Shared world      |
| Discovery records | What a player found, what they learned, and when they observed it           | Individual player |
| World changes     | Resources extracted, equipment recovered, infrastructure built or destroyed | Shared world      |

Two players can discover the same object independently. Their knowledge remains
separate, but their actions affect the same underlying object. The Timeline preserves the original
observation. System records show the latest dated reading for that pilot.

Each pilot operates one ship. The server scopes discovery reads and
writes to the pilot. Public astronomical catalog information remains
distinct from private scan findings.

## Content layers

The playable loop covers planets, belts, ore deposits and abandoned survey
ships. The table includes possible extensions. Each row describes content
that could appear through the existing actions.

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

### Survey and search progress independently

System Survey charts planets and belts. More bodies take more work to
chart. Completing the survey leaves System Scan available. There is no
point at which the system runs out of discoveries.

System Scan uses a separate richness value for each search. A system with
few planets can still yield frequent wrecks. Changing sensors changes how
quickly the two studies advance. It leaves the contents of a shared find
intact.

## Resources and abundance

A newly generated deposit contains 30–80 units of iron, copper or nickel
ore. The [find generator](../src/Helm/Discovery/Systems/Generation/CandidateGenerator.php)
chooses among the three ores with equal weight. System richness affects
how often a search succeeds. Planet and belt resource values do not
determine the ore, size or mining yield of these deposits.

A future resource profile could vary these properties independently.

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
Only the three ores above appear in mineable deposits today.

### Consumption policies

Mining reduces a shared finite reserve. An exhausted deposit leaves the
discovery pool. Each pilot retains their own last reading, including zero
if they observed exhaustion.
Stripped wrecks also leave the discovery pool. Another pilot's old wreck
report can still list the recovered module. Surveyed belts remain visible.
The older proposal for belts with diminishing yields remains open.

## Wrecks, infrastructure, and anomalies

A newly generated wreck is an unowned survey ship carrying one used
ACU, DSC or VRS Mk I sensor. Salvage transfers the existing module. A
scan records what the pilot saw, so an old report can still show a
module another pilot has since taken.

The following possibilities extend that starting set.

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
abandoned wreck may be part of starting contents. A future ship destruction event
could create a wreck from the equipment that survives. Existing, constructed, or active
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

WordPress and the simulator can generate a single deposit or wreck with
[`SystemCatalog::focusedCandidate()`](../src/Helm/Discovery/Systems/Contracts/SystemCatalog.php).
Each system has independent resource and salvage sequences starting at one.
The origin seed, star ID, find version, focus and index determine the contents
and an opaque discovery key. The generator can produce wreck 10,000 without
visiting the first 9,999. The index stays on the server.

A checkpoint allocates an index under the system lock only when a search
earns a new object. Discovering an existing object uses no index. Active
supply excludes known targets, empty deposits and unavailable wrecks.

Preserve world changes separately from generation. Algorithm changes must not
accidentally resurrect consumed rewards or invalidate existing discoveries.
Replenishment, new arrivals, and temporary events need explicit rules later.

## Focused search progression

The [continuous discovery milestone](../.plans/continuous-system-discovery.md)
tracks the combined scan. Here each search refers to one independent study
within that scan. Neither study consumes the other's work.

### Earn the next find

Each five-minute checkpoint adds work at the sensor's focus rate times
core output. The pilot keeps total study and the next discovery threshold
per system and focus. Crossing that threshold earns one useful find.
Between finds, every powered interval brings the pilot closer.

Use a bounded, seeded interval. A fixed interval makes every return
predictable. Independent rolls each checkpoint allow arbitrarily long dry
spells. A seeded interval gives varied pacing while keeping a limit on
the effort needed for another opportunity.

| Search   | First find in study hours | Additional study hours per later find |
| -------- | ------------------------: | ------------------------------------: |
| Deposit  |                         2 |                             2, 3 or 4 |
| Wreck    |                        18 |                          24, 30 or 36 |

Each later interval has three equally likely values. Divide each interval,
including the first, by the system's richness for that search. Sparse
systems use 0.75, ordinary systems 1 and rich systems 1.25.
After a find, add the next interval to the **previous threshold** so
excess work carries forward. Keep the pilot's find count separate from
the world's generation index. The system seed, search kind, pilot and
find count determine the next interval and selection draw. Restarting
or retrying gives no new draw.
Keep future thresholds and selection draws on the server.

For example, with a second interval of three study hours, a VRS Mk I at normal Epoch-S
output reaches the first and second deposits at 2h and 5h in an ordinary
system. In a rich system the same checkpoints fall at 1h 40m and 4h.
A DSC Mk I in the ordinary system reaches them at 1h 30m and 3h 35m.
Times round up to the next checkpoint. Richness affects search frequency.
Composition, quantity and equipment quality can vary independently.

In an ordinary system the ACU reaches its first wreck in 5h 10m at normal
output. The VRS takes 18h. A DSC runs out of power before reaching it and
can finish the search on a later charge. The [balance trials](../tests/_data/scenarios/system-scan-playtests/balance.md)
compare these choices over a week.

### Choose what the pilot finds

At the earned checkpoint, consider active objects of this focus that
the pilot has yet to discover. A partially mined deposit or a wreck with
recoverable equipment still qualifies. Give each eligible object one equal
chance alongside one chance to generate a new object. With U eligible
objects the probability of creating new supply is 1 / (U + 1).

| World at the checkpoint                           | Outcome                                                                       |
| ------------------------------------------------- | ----------------------------------------------------------------------------- |
| Fresh system                                      | Generate the first object.                                                    |
| Pilot knows every active object                   | Generate another object. A known find cannot pay out again as a discovery.    |
| New pilot on day 100, 45 of 50 deposits exhausted | Five existing options and one new option. The 45 empty deposits cost no work. |
| Every deposit depleted or every wreck stripped    | Generate a new object for the selected focus. Old stock stays exhausted.      |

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

The depth penalty stops increasing after 24 study hours. At that point
Epoch-E and Epoch-S request twice the starting draw and Epoch-R requests
2.5 times the starting draw. Endurance regulates the request in Efficiency
mode even at maximum depth. Restarting preserves depth.

For VRS Mk I, Epoch-S, normal mode, 100 MJ and 10 MJ/h recharge, the
following are hours of powered search from a full charge. Each column
starts at the stated study depth. The model recalculates draw at each
checkpoint and credits only the powered part of the last interval.

| Rule                               |     Fresh | 24 study hours | 72 study hours | 120 study hours |
| ---------------------------------- | --------: | -------------: | -------------: | --------------: |
| Uncapped draw                      |     23.41 |           8.01 |           1.40 |            0.32 |
| Flat starting draw                 | Sustained |      Sustained |      Sustained |       Sustained |
| Current cap at twice starting draw |     23.41 |          10.00 |          10.00 |           10.00 |

Flat draw exactly matches this ship's recharge. The cap keeps the first
power failure and makes later searches viable. At depth the scanner uses
20 MJ/h, so the battery loses 10 MJ/h. In this example the pilot can
keep finding deposits over multiple charges.

### A search across charges

Count only deposits in an ordinary system with the VRS configuration above.
For this example each later interval costs three study hours. Thresholds are 2, 5, 8
and so on. These are controlled inputs for checking the arithmetic.

| Checkpoint                                   | Result                                                                                                   |
| -------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| 5 minutes                                    | 0.0833 study hours, no find, no new supply.                                                              |
| 2 hours                                      | First find, 99.44 MJ left.                                                                               |
| 5 hours                                      | Second find, 96.27 MJ left.                                                                              |
| 23h 25m checkpoint                           | Power failed partway through the interval. Eight finds, 23.4054 study hours retained, next threshold 26. |
| Full recharge, then 2h 40m scanning          | Ninth find at 26.0720 total study hours. The extra 0.0720 counts toward 29.                              |
| Later full charge starting at 72 study hours | The 25th find arrives two hours later at 74, with 80 MJ remaining.                                       |

Manual stop preserves completed checkpoints and discards the unfinished
interval. Power failure credits the affordable fraction, including any
threshold crossed. Use the committed interval's rates even if processing
runs late. Apply new equipment or power settings to future intervals.
Surveying leaves both searches parked. Resuming System Scan in that
system continues both studies.

All interval factors, richness values, selection weights and the power
cap are provisional. [SCAN-20](../.plans/tasks/scan-20-balance-continued-system-searches.md)
will compare actual yields, energy costs and supply across populations.

## Private observations and concurrency

The Timeline keeps the original scan. A deposit that started at 4,000 units
might have 800 left when you find it. After you mine 500, System records
shows **300 / 4,000 units · 800 at discovery** and the time you last observed
it. You keep that reading after leaving the system. If another pilot
mines the last 300, your record still shows 300. It can be stale even while
you are in the system. Salvage likewise updates only your own wreck record.

Discovery, mining and salvage record what you learned at the relevant
checkpoint. Opening records, switching tabs and jumping never sample
shared stock. Pilots who never discovered a target cannot read it or learn
about it through aggregate counts.

Concurrent scanning does not create an exclusive claim:

-   Different players can independently discover the same object.
-   A unique player/object constraint prevents duplicate discovery records for one
    player, even if a worker retries the checkpoint.
-   Check candidate availability consistently when committing a discovery. If
    consumption wins that ordering, do not reveal an exhausted reward as available.
-   A discovery committed before exhaustion remains a valid observation, without
    guaranteeing later extraction.
-   Mining and salvage atomically update shared availability and award only what
    was actually taken. Two ships cannot both receive the final units or component.
-   Action retries cannot repeat discoveries, charges, or rewards.

Unknown reserves and confirmed zero both disable mining. A saved positive
reading or a salvageable wreck allows a draft. Before charging for the first
cycle, the server checks the known target and rejects an exhausted deposit
or a wreck with no available module. A rejected draft cannot be confirmed
again. The saved reading stays unchanged. A competing pilot can still
take the last ore or module during a paid cycle. Recovery checks the
shared pool again before awarding cargo.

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
-   **Further content.** Alien activity, detailed planetary work, unusual
    astronomy, and dynamic events can build on the discovery records.

## What exists today

The structural generator produces planets and belts deterministically.
[SCAN-09](../.plans/tasks/scan-09-include-confirmed-planets-in-surveys.md)
tracks confirmed catalog planets missing from some surveys. The separate
find generator supplies deposits and wrecks on demand.

Sol has authored planets and belts. Its deposits and wrecks follow the
same search rules as other systems. Scanning does not generate stations,
anomalies or encounters with other pilots.

The broader [world generation document](generation.md) sketches generated
stations and anomalies and a resource-presence model. Those sketches do not fully
match the current code. Gas clouds have been discussed as resource sources but
have no implemented generation model.

### Presentation scope

The Bridge uses its existing map, draft, Timeline and records dialog. The
scan ring tracks the next checkpoint. Prospecting and Wreck hunting show
effective search speed relative to a VRS Mk I on Epoch-S at normal power.
Each bar marks 1×. Length represents speed, with no prediction of the next find.

The endurance estimate assumes the same settings, accounts for rising draw
and recharge at each checkpoint, and includes a partial final cycle.
A regulated scan shows “No drain”. Expand Findings for this attempt’s
discovery times and original observations. Untimed entries keep the list
alone. Open system records for dated readings and recovery controls.
