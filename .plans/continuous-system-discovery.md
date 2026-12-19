# Continuous system discovery

Active on `feat/continuous-system-discovery` under
[SCAN-10](tasks/scan-10-fix-focused-scan-progression.md).
See the [current rules](../docs/system-scanning.md) and the
[original proposal](../docs/ideas/system-discoveries.md#continuing-discovery-in-an-old-system).

## Remaining work

The combined scan is implemented in `871bcd8`. The [verification record](#combined-scan-verification)
separates automated coverage, controlled fixtures and independent workers.

-   Verify reserve refresh across ships, accounts and open browser
    sessions using real mining in **SCAN-19**.
-   Compare the single-seed baseline with other systems and populations
    in **SCAN-20**. This can run alongside the multiplayer checks.
-   Run the full flight below in **SCAN-21** before closing SCAN-10.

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
covers independent workers and claim takeover. The multiplayer flight
remains in SCAN-21.

### Local query checks

A disposable MariaDB 10.6.27 instance used the [knowledge table](../src/Helm/Database/Schema.php)
with InnoDB and `utf8mb4_unicode_ci`. One pilot had 10,000 deposits and
five planets in one system. A second pilot had 10,000 deposits there.
[ANALYZE](https://mariadb.com/docs/server/reference/sql-statements/administrative-sql-statements/analyze-and-explain-statements/analyze-statement)
gave the following results for this distribution.

| Read | Observed behavior |
| --- | --- |
| Current full list ordered by ID | Examined 20,005 rows and returned 10,005 observations for decoding. |
| Pilot, node and exact key | Used the unique `player_discovery` index. One matching row or none. |
| Six candidate keys, one missing | Returned five keys using only the index. No observation JSON needed. |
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

Two repeatable-read sessions used the same pilot and different ships.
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

Use a controlled 100-unit deposit for the following arithmetic. Ordinary
deposits start with 30–80 units. Repeat the flight with a generated
deposit and adjust the expected amounts to match.

Elias finds the 100-unit deposit. Mira cannot see it until her
own search finds it. Elias leaves Sol. Mira mines 30 units. Both pilots
can now read 70 remaining in the Bridge and through MCP. Neither learns
who mined it. Their earlier scan results still describe the original find.
When the deposit runs dry both see zero. A third pilot never learns of it.

Repeat with every deposit empty and every wreck stripped. Further effort
can still reveal new ore and new wrecks. Each recovered module has a
single owner. Changing ships, restarting a scan or replaying a checkpoint
never refills a deposit or replaces transferred equipment.

## Rules to preserve

-   System Survey finishes when charted. One System Scan advances both
    mineral and wreck searches and uses one power charge. Only a manual
    stop or power depletion ends normal scanning. No automatic restart,
    reserve cutoff or PvP detection in this pass.
-   Effort belongs to the pilot, system and search category. Pilot progress is
    independent of how many objects the world has generated. All ships
    owned by one pilot share the same discoveries.
-   Shared objects have stable identities and finite contents. Existing
    active objects can be discovered independently. Generate additional
    objects on demand without enumerating an infinite catalog.
-   Keep private knowledge separate from current supply. Return current
    reserves on each authorized read, including remote reads. Preserve
    historical observations, including those shown in the Timeline.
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
| Current reserves through REST, MCP and Bridge  | [SCAN-18](tasks/scan-18-expose-known-deposit-reserves.md), [SCAN-19](tasks/scan-19-show-current-deposit-reserves.md)                                                                          | 2–3              |
| Balance and multiplayer verification           | [SCAN-20](tasks/scan-20-balance-continued-system-searches.md), [SCAN-21](tasks/scan-21-verify-day-100-discovery.md)                                                                           | 2–4              |
| **Total**                                      | **Nine tasks**                                                                                                                                                                                | **9–15**         |

## Combined scan decision

Keep the [two exploration actions](../docs/system-scanning.md#in-system-scan-lineup).
Use the existing action, confirmation, stop control and timeline. The
Bridge and abilities offer a finite survey and a continuous scan. The
latter retains independent study and thresholds for deposits and wrecks.
Only the shared depth drives power cost. Keep the pilot's original
observations in the Timeline and show current reserves in system records.

The [Ship Scan playtest](tasks/scan-22-playtest-active-ship-detection.md)
is a separate proposal. Operational contacts, passive warnings and
achievements are outside this milestone. A pilot-configured safety reserve
is a possible later change. It must never silently restart an idle ship.

## Decisions to test

How often should a find reveal existing supply versus create new supply?
Compare sparse and rich systems under different player counts. Measure
whether extra pilots create too much ore or equipment. The example density
ranges in the proposal are hypotheses. Avoid rewarding an unused alternate
account with a guaranteed new deposit.

Measure the provisional draw cap at 24 hours of shared depth, the eight
study hours for an ordinary first wreck and the longer later intervals.
Check ACU endurance and whether frequent deposits sustain interest between
wreck finds. Route scanning and navigation costs stay unchanged.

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
rule. SCAN-20 still needs to measure repeat searching and actual depletion.

`bin/test-wpunit --filter='SystemActionsTest|SystemDiscoveryTest'` passed
57 existing tests with 485 assertions. These establish the baseline only.
The day 100 flight and concurrency checks remain pending.

### SCAN-14 generation checks

WordPress and the simulator produced identical deposits and wrecks at
index 10,000. The [generator tests](../tests/Wpunit/Discovery/Systems/CandidateGeneratorTest.php)
pin both results for Sol, vary request order and compare 32 origin seeds.
Catalog reads left supply, derelict inventory and pilot knowledge unchanged.

A separate sample walked indices 10,000 down to 1 for each focus in Sol
with seed `system-discovery-review`. All 20,000 keys were distinct. Deposits
included 3,373 iron, 3,332 nickel and 3,295 copper pockets, covering every
quantity from 30 to 80 units. Wrecks carried 3,402 DSC, 3,312 VRS and
3,286 ACU Mk I sensors. SCAN-20 will evaluate the balance.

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

The WordPress suite exercises both finds for one charge, cross-ship resume,
claim conflicts, allocation rollback, 45 depleted deposits among 50 and
private current quantities of 100, 70 and zero through REST and the
registered ability. [SCAN-18](tasks/scan-18-expose-known-deposit-reserves.md#verification)
used ten mining cycles and verified the same values through authenticated
MCP after both discovery ships jumped away. The simulator also runs
real mining and repeated scans across recharges. Storybook
covers draft, running, narrow and depleted cards. Bridge tests cover
returning to a visible tab, unknown reserves and disabled mining at zero.

On a disposable WordPress Origin, one pilot mined all 80 units via MCP
while another had a Chromium draft open. Returning to the draft showed
zero and disabled Confirm. A second check set reserves to zero immediately
before Confirm. The request returned 422, refreshed the draft and left
the ship's power and action slot unchanged. Authenticated MCP also rejected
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
verified 18 forced overlaps in one system per pair. Two ships of one
pilot retained both contributions without duplicate findings. Racing a
scan against final extraction or salvage honored both commit orders.
Injected failures and expired claims preserved charges and inventory.
Two browser sessions and economy trials across seeds remain.
Keep SCAN-10 open until SCAN-21 verifies the multiplayer flight.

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
