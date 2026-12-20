# Continuous system discovery

Completed locally on `feat/continuous-system-discovery` under
[SCAN-10](tasks/scan-10-fix-focused-scan-progression.md).
See the [current rules](../docs/system-scanning.md) and the
[original proposal](../docs/ideas/system-discoveries.md#continuing-discovery-in-an-old-system).

## Outcome

[SCAN-13 through SCAN-21](#delivery-and-effort) are complete. The
[closing replay](#closing-replay) found ten deposits and a wreck on
one charge with the original VRS setup. The [day 100 flight](#day-100-flight)
verified saved readings, depletion, new supply and independent recovery.

The [balance trials](../tests/_data/scenarios/system-scan-playtests/balance.md)
cover simulated check-in patterns. Whether players enjoy waiting across
multiple charges remains a playtest question.

## Discovery read costs

[SCAN-23](tasks/scan-23-look-up-recovery-targets-by-key.md) limits recovery
to the selected observation. [SCAN-24](tasks/scan-24-limit-survey-reads-to-structural-keys.md)
and [SCAN-12](tasks/scan-12-reuse-survey-candidates-per-checkpoint.md)
use one ordered list of current bodies per structural checkpoint. Preview,
launch and resolution normally read just the matching keys. System records
reuse the list already loaded for the response.

[SCAN-25](tasks/scan-25-evaluate-paging-private-system-records.md) remains
open for evaluating smaller responses. The two-session survey check below
covers the survey lock and observations. [SCAN-17](tasks/scan-17-verify-concurrent-discovery-and-recovery.md#verification)
covers independent workers and claim takeover. The [multiplayer flight](#day-100-flight)
adds a two-worker check with the current scan rates.

### Local query checks

A disposable MariaDB 10.6.27 instance used the [knowledge table](../src/Helm/Database/Schema.php)
with InnoDB and `utf8mb4_unicode_ci`. One pilot had 10,000 deposits and
five planets in one system. A second pilot had 10,000 deposits there.
[ANALYZE](https://mariadb.com/docs/server/reference/sql-statements/administrative-sql-statements/analyze-and-explain-statements/analyze-statement)
gave the following results for this distribution.

| Read                            | Observed behavior                                                                                                            |
| ------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| Current full list ordered by ID | Examined 20,005 rows and returned 10,005 observations for decoding.                                                          |
| Pilot, node and exact key       | Used the unique `player_discovery` index. One matching row or none.                                                          |
| Six candidate keys, one missing | Returned five keys using only the index. No observation JSON needed.                                                         |
| Eleven IDs after skipping 9,900 | Offset and cursor returned the same IDs. The session recorded 9,910 previous-index reads with offset and 10 with the cursor. |

The [composite index](https://dev.mysql.com/doc/refman/8.4/en/multiple-column-indexes.html)
already supports both targeted queries. An uppercase input matched a
lowercase key under this collation. Keep exact identity checks in PHP.
The paging comparison selected IDs only. It does not measure a full
WordPress response, reserve joins or browser rendering.

### Concurrency check

Under repeatable read, one session selected two absent structural keys
for pilot 3 at node 9 with `FOR UPDATE`. A second session inserting the
first observation for pilot 4 at node 10 hit error 1205 with a one-second
wait limit. The insert succeeded when the first query used a plain read.
This tests a proposed query in isolation.

[InnoDB locking reads](https://dev.mysql.com/doc/refman/8.4/en/innodb-locks-set.html)
can cover index gaps. A [consistent read](https://dev.mysql.com/doc/refman/8.4/en/innodb-consistent-read.html)
can reuse a snapshot created before the system lock was acquired. Test
both cases. Preserve atomic insert results and the existing checkpoint
retry boundary.

### Survey verification

With 10,000 unrelated observations, each of preview, launch and resolution
issued one key query for nine current bodies. MariaDB 11.8.3 selected
`player_discovery` for all three. The full records request read observation
JSON once. This measures SQL and coverage, not browser rendering time.

A concurrency fixture assigned a second ship to one pilot to exercise
two repeatable-read sessions against the same private records.
The second took a snapshot before waiting on the node. With MariaDB
snapshot isolation disabled for the test sessions, the second ship
counted all nine committed bodies and claimed none. With it enabled,
MariaDB rejected the stale work update. A fresh transaction saw the same
nine bodies. Both runs preserved the first timestamps.

In both modes, a stale launch returned HTTP 409 before reading any
candidate keys. While the launch transaction remained open, another
pilot recorded a first observation in a different system without waiting
for rollback. See
[SCAN-24](tasks/scan-24-limit-survey-reads-to-structural-keys.md#verification)
for fixture limits and retry tests.

## The flight to prove

On day 100, Mira knows 50 deposits in Sol. Only five still contain ore.
Elias arrives with no knowledge of them. His first successful mineral
search can reveal one of those five or uncover a new deposit. Nobody
has to work through the 45 depleted deposits.

Use a separate controlled 100-unit deposit unknown to both pilots.
Ordinary deposits start with 30–80 units. Repeat the flight with a generated
deposit and adjust the expected amounts to match.

Elias finds the 100-unit deposit. Mira cannot see it until her
own search finds it. Elias leaves Sol. Mira mines 30 units. She sees 70
in the Bridge and MCP. Elias retains his dated reading of 100 even
on return. When Mira empties the deposit she records zero. Both Timeline
entries retain the original 100. A third pilot never learns of it.

Repeat with every deposit empty and every wreck stripped. Further effort
can still reveal new ore and new wrecks. Each recovered module has a
single owner. Restarting a scan or replaying a checkpoint never refills
a deposit or replaces transferred equipment.

## Rules to preserve

-   System Survey finishes when charted. One System Scan advances both
    mineral and wreck searches and uses one power charge. Only a manual
    stop or power depletion ends normal scanning. No automatic restart,
    reserve cutoff or PvP detection in this pass.
-   Each pilot operates one ship. Discoveries belong to the pilot. Track
    effort per pilot, system and search category, independently of how
    many objects the world has generated.
-   Shared objects have stable identities and finite contents. Existing
    active objects can be discovered independently. Generate additional
    objects on demand without enumerating an infinite catalog.
-   Local and remote records show the same saved reading. Only discovery
    and recovery update it. Keep the original observation in the Timeline.
    [Rechecking known targets](tasks/scan-26-recheck-known-system-discoveries.md)
    is a separate proposal.
-   Use the same game rules in WordPress and the simulator. Keep the
    Bridge and `helm/system-discoveries` consistent. No new gameplay CLI.
-   Use clean test databases and rebuild the local Helm Stack for schema
    changes. No legacy migrations or backfills.

## Delivery and effort

Estimate for one developer familiar with Helm, including review and tests.
The ranges cover an initial playable balance pass. Longer economy
playtests and unattended real-time waits are outside the estimate.

| Work                                           | Tasks                                                                                                                                                                                         | Engineering days |
| ---------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------- |
| Search rules and deterministic content         | [SCAN-13](tasks/scan-13-define-focused-search-progression.md), [SCAN-14](tasks/scan-14-generate-repeatable-system-finds.md)                                                                   | 2–3              |
| Active supply, scan checkpoints and contention | [SCAN-15](tasks/scan-15-track-active-system-supply.md), [SCAN-16](tasks/scan-16-resolve-continuous-focused-searches.md), [SCAN-17](tasks/scan-17-verify-concurrent-discovery-and-recovery.md) | 3–5              |
| Saved readings through REST, MCP and Bridge    | [SCAN-18](tasks/scan-18-expose-known-deposit-reserves.md), [SCAN-19](tasks/scan-19-show-current-deposit-reserves.md)                                                                          | 2–3              |
| Balance and multiplayer verification           | [SCAN-20](tasks/scan-20-balance-continued-system-searches.md), [SCAN-21](tasks/scan-21-verify-day-100-discovery.md)                                                                           | 2–4              |
| **Total**                                      | **Nine tasks**                                                                                                                                                                                | **9–15**         |

## Combined scan decision

Keep the [two exploration actions](../docs/system-scanning.md#in-system-scan-lineup).
Use the existing action, confirmation, stop control and timeline. The
Bridge and abilities offer a finite survey and a continuous scan. Each
search keeps its own work and thresholds for deposits and wrecks.
Only the shared depth drives power cost. Keep the pilot's original
observations in the Timeline and show dated readings in system records.

The [Ship Scan playtest](tasks/scan-22-playtest-active-ship-detection.md)
is a separate proposal. Operational contacts, passive warnings and
achievements are outside this milestone. A pilot-configured safety reserve
is a possible later change. It must never silently restart an idle ship.

## Balance decisions

Each active target unknown to the pilot has the same weight as the
option to create a new one. More pilots can compete for the same supply.
In the 12-hour ACU trial, 100% of solo pilots recovered a component,
compared with 39% in groups of ten.

In a system with ordinary richness, the first deposit takes two hours
of mineral work and the first wreck takes eighteen hours of wreck work.
The shared depth multiplier stops growing at 24 hours. Sensor and core
choices affect elapsed time and power draw. See the [current rules](../docs/system-scanning.md)
and [core comparison](../tests/_data/scenarios/system-scan-playtests/balance.md#core-choices).

## Boundaries

Keep existing mining batch rules and prepaid cycles. Cargo sizing belongs
to [SCAN-11](tasks/scan-11-fit-mining-batches-to-cargo-space.md). Use the
current resources and equipment for the first pass. New trading systems,
respawning old rewards, live remote wreck inventories, a dedicated push
service and a redesign of the system map are outside this milestone.

## Verification record

### SCAN-13 design checks

Ran the [matrix playtest](../tests/_data/scenarios/system-scan-playtests/README.md)
on the local stack with seed `system-discovery-review`. Sol, VRS Mk I,
normal Epoch-S, 100 MJ produced one deposit at 2h and exhausted power
during the 23h 25m checkpoint at 23.405 study hours and 334.054 MJ gross.
The experiment ran in the detached simulator. The running game is unchanged.

A separate calculation using the product rates and five-minute intervals
matched the recorded study and gross energy within 0.001 for all 18 focused
cases. The [worked examples](../docs/system-scanning.md#a-search-across-charges)
use the current cap, with controlled thresholds for repeatability. Across
three sensors, three cores, three modes and two focuses, the smallest net
draw at the cap was 1.858 MJ/h. The least productive configuration still
earned 2.195 study hours on a full 100 MJ charge at depth. Some intervals
therefore need multiple charges. These projections predate the combined scan in SCAN-16.

As a supply check, start with zero deposits. Give each arriving pilot
exactly one successful search and assume no extraction. From each possible
active count U, move a fraction 1 / (U + 1) of its probability to U + 1
and keep the rest at U. The expected total is 3.88 deposits after 10
pilots and 13.50 after 100. Always reusing existing supply leaves one,
while always generating gives one per pilot. This isolates the selection
rule. The [balance trials](../tests/_data/scenarios/system-scan-playtests/balance.md) measured repeat searching and actual depletion.

`bin/test-wpunit --filter='SystemActionsTest|SystemDiscoveryTest'` passed
57 existing tests with 485 assertions. These establish the baseline only.
See the later [flight](#day-100-flight) for multiplayer results.

### SCAN-14 generation checks

WordPress and the simulator produced identical deposits and wrecks at
index 10,000. The [generator tests](../tests/Wpunit/Discovery/Systems/CandidateGeneratorTest.php)
pin both results for Sol, vary request order and compare 32 origin seeds.
Catalog reads left supply, derelict inventory and pilot knowledge unchanged.

A separate sample walked indices 10,000 down to 1 for each focus in Sol
with seed `system-discovery-review`. All 20,000 keys were distinct. Deposits
included 3,373 iron, 3,332 nickel and 3,295 copper pockets, covering every
quantity from 30 to 80 units. Wrecks carried 3,402 DSC, 3,312 VRS and
3,286 ACU Mk I sensors. SCAN-20 retained these generation weights.

The [simulation](../tests/Wpunit/Simulation/SystemDiscoveryTest.php)
recorded generated finds directly under the system lock, then mined all
three ores and recovered all three sensors through normal actions. Sol's
structure and survey coverage stayed unchanged. A seeded B2V system with
no planets or belts still required one survey checkpoint after a deposit
was recorded. SCAN-16 retired the prototype targets.

The catalog now returns immutable survey, deposit and wreck candidates.
A one-off comparison with the pre-SCAN-14 generator covered 101 systems.
All 753 fixed candidates matched their previous identities, starting
contents and study thresholds. The survey results expose only the
structural fields, even when the underlying body has resource data.

`bin/test-wpunit` passed 1,129 tests with 11,764 assertions.
`composer analyse`, `composer lint` and `git diff --check` passed.

## Combined scan verification

The [playtest matrix](../tests/_data/scenarios/system-scan-playtests/README.md#combined-system-scan)
covers three sensors and three power modes in seeded Sol. The simulator
exercised the matrix, expedition, repeat scan, contested recovery and
near-full hold. A separate check replayed all four JSON action sequences.
The contention fixture deliberately grants knowledge to the second pilot.

The WordPress suite exercises both finds for one charge, retained work,
claim conflicts, allocation rollback, 45 depleted deposits among 50 and
private readings through REST and the registered ability.
[SCAN-19](tasks/scan-19-show-current-deposit-reserves.md#verification)
replaces [SCAN-18's live reads](tasks/scan-18-expose-known-deposit-reserves.md#verification).
The miner recorded 100, 70 and zero while a second pilot retained 100. Confirming a stale mining draft failed without charging the ship.
The simulator runs real mining and repeated scans across recharges.

Authenticated MCP also rejected
an exhausted deposit and a repeated structural survey. Backdating a System
Scan by 13 hours produced distinct discovery times across 156 checkpoints.

Two independent workers claimed separate salvage actions against the
same wreck in eight forced overlaps. Each pair transferred one component
with no retries. In the last two runs one hold was full. A separate query
listed five active deposits while another connection held a deposit in
a different system. These are small fixtures with seeded knowledge.

On a clean development stack, [SCAN-15](tasks/scan-15-track-active-system-supply.md#verification)
verified matching deposit and wreck availability in WordPress and simulation.
With 100,000 deposits in one system and five active, MariaDB 10.6 used
`available_deposits` and read five deposit rows. Independent connections
also verified overlapping deposit creation, wreck creation and first
observations in different systems. The two-session WordPress test reproduced
a lock timeout before removing the locking lookup for a missing wreck.
An injected timeout during wreck registration verified that the worker
rolled back the ship and module, then recorded one find on retry.

[SCAN-17](tasks/scan-17-verify-concurrent-discovery-and-recovery.md#verification)
verified 18 forced overlaps in one system per pair. A test fixture using
two ships for one pilot retained both contributions without duplicate findings. Racing a
scan against final extraction or salvage honored both commit orders.
Injected failures and expired claims preserved charges and inventory.
The [flight](#day-100-flight) adds independent browser sessions.

### Local checks

-   Fresh Slic WordPress suite passed 1,141 tests with 11,997 assertions.
    The late arrival test uses a fixed Sol seed to share a seven-unit
    deposit, mine it, and verify a third pilot gets a new find after
    complete depletion.
-   Vitest passed 1,398 tests and Playwright passed 59. The interactive Storybook test confirms
    that stopping preserves both finds in system records. Chromium also
    exercised Confirm, a simulated checkpoint and Stop on the draft.
-   PHPStan, PHPCS, TypeScript, JavaScript lint and the production build
    passed. Webpack reported an asset size warning for a 518 KiB chunk.

## Day 100 flight

[SCAN-21](tasks/scan-21-verify-day-100-discovery.md) ran on a disposable
WordPress 7.2 Origin with PHP 8.5 and MariaDB 10.6. The Origin used a fresh
product catalog and seed `scan21-verification`. Three subscriber accounts
had one ship each. An accelerated game clock drove the normal action queue.
The fixture supplied a known Sol to Proxima Centauri route. Both directions
used jump actions. The clock did not advance the browser's countdown.

### Late arrival and private readings

Mira started with 50 observations dated 99 days earlier. We set 45 deposits
to zero. The availability query returned exactly five keys. Nova's first
success in sparse Sol came after 2h 40m and generated a 49-unit pocket.
Nova mined all 49. In the [simulator](../tests/Wpunit/Simulation/SystemDiscoveryTest.php),
the late arrival instead found an existing pocket with seven units left.
Neither pilot had to discover spent deposits first.

We then added a separate 100-unit deposit. Elias found it with a normal
System Scan. Mira's list still contained 50 entries until her own scan
found the same pocket. Elias jumped away, Mira mined three ten-unit cycles
and stopped, Elias returned, then Mira mined the rest.

| Reading in Sol                       | Mira | Elias | Nova    |
| ------------------------------------ | ---- | ----- | ------- |
| After independent discovery          | 100  | 100   | Unknown |
| After mining 30 while Elias was away | 70   | 100   | Unknown |
| After return and final extraction    | 0    | 100   | Unknown |

Two Chromium sessions showed the dated 70 and zero readings alongside
Mira's original 100. Elias kept the same timestamp and 100. Remote mining
was disabled. Both Timeline entries retained 100. A stale local mining
order failed before charging. Signing in as Nova in Mira's browser context
showed Nova's own exhausted 49-unit pocket. Nova never saw the shared one.

Authenticated MCP and ship REST reads agreed on the observation lists.
In Proxima Centauri, ordinary scans independently found the same generated
66-unit pocket. The miner saw 36 and then zero. The visitor kept 66
away and back. The generated repeat used the APIs. The browser checks
used the controlled example. The simulator regression runs both variants
with a separate seed and derives the generated quantity from the first find.

### Supply, interruption and retries

-   A controlled two-module wreck let Mira recover the VRS and stop.
    Elias found the remaining ACU and took it. The original flight exposed
    a 3 MJ charge for Mira's stale salvage order. The [launch regression](../tests/Wpunit/Discovery/Systems/RestTest.php)
    now checks that an already stripped wreck costs nothing and leaves
    the saved reading unchanged. [SCAN-26](tasks/scan-26-recheck-known-system-discoveries.md)
    considers cheaper rechecks. Normal generated wrecks carry one module.
-   After clearing the five remaining historical reserves, both availability
    lists were empty. With wreck work placed near its threshold, Nova found
    a new wreck, stopped, resumed and found a new 67-unit deposit. Both
    work totals increased. Nova recovered the new DSC. The old wreck
    stayed stripped and the controlled deposit stayed empty. The structural
    survey completed and a repeat order was rejected.
-   Two workers processed different pilots at one deadline. We placed
    both searches near their thresholds and held the first transaction
    until the second attempted the system lock. Each pilot recorded a
    distinct deposit and wreck at five minutes. Both ships ran out of
    power and remained idle a day later. Restarting one manually advanced
    both retained totals from 23.540 to 23.623 hours.
-   An injected database lock timeout on the observation write rolled
    back an inventory transfer. The same module stayed aboard the wreck.
    The scheduled retry transferred it once for 3 MJ. The next queue
    pass did no work. See [SCAN-17](tasks/scan-17-verify-concurrent-discovery-and-recovery.md#verification)
    for lease takeover and both recovery race orderings.
-   With spare modules supplied to the hold and fitted through the refit
    service, ACU and Rapid quoted 48.4 MJ/h at full depth in Normal mode.
    Endurance in Efficiency mode ran 576 checkpoints over 48 game hours
    at 2.5 MJ/h until stopped. A separate restart and stop in the Bridge
    produced the same manual stop reason through MCP.

### Visibility and limits

Anonymous and other-pilot REST requests failed with 401 and 403 respectively.
MCP denied another pilot's records and action. The catalog snapshot
contained 4,060 stars in 3,873 systems. The public presence query counted
three player ships in Sol and excluded wrecks. Six delayed ship logs and
the public comments feed mentioned activity without target keys, module
names or ore readings. We invoked the publisher after its delay and did
not wait for a real hourly schedule.

Keep operator diagnostics private. The local MCP adapter logged the
submitted key on rejection. Helm's retry log identified the pilot, system
and wreck involved in the injected failure. Keep debug files outside
public paths. This check covered the fixture's responses and log entries,
not every possible narrative or hosting configuration.

The clean WordPress suite passed 1,178 tests with 12,524 assertions.
Vitest passed 1,405 tests and Playwright passed 59. PHPStan, project
lint, type checking and the production build passed. Webpack still
warned about a 518 KiB chunk. Live browser checks used the local server
without persistent object caching. Seed choices and forced checkpoints
test specific outcomes. Use the [balance trials](../tests/_data/scenarios/system-scan-playtests/balance.md)
to compare their frequency.

## Closing replay

Ran all five [simulation playtests](../tests/_data/scenarios/system-scan-playtests/README.md)
with seed `system-discovery-review`. In the 18-case matrix all nine
structural surveys completed. All nine Standard core searches found
multiple targets before power depletion. VRS in Normal mode made its
first find at 1h 40m. It found ten deposits and one wreck for 334.054 MJ
of gross draw over 23h 25m, including power supplied by recharge.

In `repeat-focus`, the pilot stopped at the first deposit and finished
charting Sol. The resumed scan found nine more deposits and a wreck.
After recharging, a manual restart found four more deposits. The contention
case split 15 units of ore into ten and five, and awarded the single
module once. The two competitors had seeded knowledge in that case.
The [flight](#day-100-flight) exercised independent discoveries.

A full charge still does not guarantee a find. Five of 2,430 scans in
the balance trials ended without one. All five were third ACU charges.
The pilot keeps the work toward the next discovery.
