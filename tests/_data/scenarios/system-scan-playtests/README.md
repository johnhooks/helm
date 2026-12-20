# Manual system-scan playtests

These are repeatable gameplay experiments, not balance assertions. They run the
production action handlers and memory repositories in a detached world. They do not
operate the player's ships. No rates or rules are changed by these files.

Run from the plugin directory in Lando:

```bash
lando wp eval-file /app/wp-content/plugins/helm/tests/_data/scenarios/system-scan-playtests/run.php all --use-include
```

Replace `all` with one case below. Use `--use-include` because the driver declares
strict types and a namespace. Redirect JSON reports to the ignored `artifacts/`
directory if you want to retain a local run.

| Case             | What to play through                                                                                                                                            | What to watch                                                                                         |
| ---------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| `matrix`         | All three sensors, both actions, all three power modes, starting full in Sol. Each scan runs to structural completion or depletion, bounded at 72 hours.        | First-find time, total study, gross energy, empty scanning time, and module specialization.           |
| `expedition`     | Survey, prospect, drain the deposit, find a wreck, recover its actual equipment, with each module.                                                              | Total check-in time, recovery pacing, remaining hold space, and whether the ship can finish the loop. |
| `repeat-focus`   | Find a deposit, chart the system, resume both searches to exhaustion, recharge for ten hours, and resume again.                                                 | Separate survey work, retained scan depth and repeat discoveries.                                     |
| `contention`     | Two pilots get knowledge of the same two targets, then start mining at the same checkpoint and salvage at the same checkpoint. A third pilot arrives afterward. | Award totals, contested paid cycles, processing-order advantage, and skipping consumed targets.       |
| `near-full-hold` | Mine with room for seven units, first with batches of ten and then batches of one.                                                                              | Whether the default batch strands usable hold space and what the player can change.                   |

The contention case gives pilot two the first pilot’s targets and sets the shared
pool to 15 remaining units. The near-full-hold case deliberately adds filler cargo.
These are marked fixtures. Neither case reserves a target or bypasses acquisition
rules. Checkpoint ties use the simulator's normal processing order; this is
interleaved competition, not a parallel database stress test.

The three JSON files also run through the ordinary scenario command:

```bash
lando wp helm sim run /app/wp-content/plugins/helm/tests/_data/scenarios/system-scan-playtests/full-loop.json --format=json
```

`unattended-repeat.json` models checking in long after depletion. The ship may have
recharged by then. `stop-and-switch.json` models short interruptions and separate
focuses. JSON actions execute sequentially; use the PHP driver for overlapping
operations. Travel and the economy are outside these experiments.

## Combined System Scan

The [balance report](balance.md) compares two tuning passes against the
[90-seed baseline](baseline.md). To replay weekly check-ins and interrupted
searches, run the standalone `balance` case with one or more Origin seeds. It
defaults to `system-discovery-review` and runs separately from `all`. Use `cores`
for a seven-day comparison of ten fits with daily check-ins. Each fit gets a fresh
copy of the same system. The output includes starts, time to the first discovery of
each kind in minutes, and weekly totals.

```bash
lando wp eval-file /app/wp-content/plugins/helm/tests/_data/scenarios/system-scan-playtests/run.php balance scan-20-0 scan-20-2 --use-include
lando wp eval-file /app/wp-content/plugins/helm/tests/_data/scenarios/system-scan-playtests/run.php cores scan-20-0 scan-20-2 --use-include
```

In Sol with seed `system-discovery-review`, these are the results of one
uninterrupted scan from a full 100 MJ charge, in normal mode. Elapsed time is the
checkpoint that reported power depletion. Gross draw includes the energy the core
supplied during the scan.

| Sensor   | First find | Elapsed | Deposits | Wrecks | Gross MJ |
| -------- | ---------- | ------- | -------: | -----: | -------: |
| VRS Mk I | 1h 40m     | 23h 25m |       10 |      1 |   334.05 |
| DSC Mk I | 1h 10m     | 23h 25m |       13 |      1 |   334.05 |
| ACU Mk I | 2h 20m     | 11h 20m |        2 |      1 |   212.56 |

In the repeat run the first pilot stopped after one deposit, surveyed the system and
resumed. The next run yielded nine more deposits and one wreck. After ten idle hours
another scan yielded four deposits and no wreck. This is a single seed with no other
pilot extracting supply.

## Historical baseline before combined scans

The following observations describe the retired separate actions.

Normal mode, Epoch-S, full initial power, Sol, seed `system-discovery-review`:

| Sensor | Full system survey | First deposit | First wreck |
| ------ | -----------------: | ------------: | ----------: |
| VRS    |             2h 30m |            2h |          3h |
| ACU    |             3h 40m |        2h 55m |          2h |
| DSC    |             3h 15m |        1h 30m |      4h 20m |

The intended specialization is visible. VRS surveys fastest, DSC finds resources
fastest, and ACU finds salvage fastest. These are checkpoint-observed times.
Depletion can occur within the last five-minute checkpoint, so a reading after
processing may already show a little recharge.

The biggest gameplay gaps are content depth and recovery pacing:

-   Each system currently has one cheap ore pocket and one wreck with the same ACU.
    The normal VRS resource scan finds its pocket after two hours, then runs for
    another 21h 25m without a second finding. Deeper scanning currently increases
    cost without revealing a richer deposit tier. This is a
    [focused scan progression bug](../../../../.plans/tasks/scan-10-fix-focused-scan-progression.md).
-   A resumed resource scan after consumption or discovery cannot generate another
    pool. In the repeat-focus run, the first resumed search found nothing for about
    21h 20m. After recharging, another found nothing for about 8h 20m. Retained work
    makes the later attempt more expensive.
-   Sol's 59 ore units take six minutes to mine. One component takes one minute to
    salvage. That is placeholder pacing, far shorter than the intended day-or-two
    recovery loop. Together they occupy only about a tenth of a starter hold.
-   Two miners racing for 15 units collect 10 and 5 when processed every minute. A
    [delayed sweep](../../../../.plans/tasks/actions-10-order-overdue-recovery-checkpoints.md)
    after two minutes instead awards 15 and 0. With on-time processing, the first
    miner pays for another checkpoint before learning that the pool is empty. Two
    salvagers pay 3 MJ each, but only one receives the module. Nothing is
    duplicated.
-   A late pilot still spends time discovering the dry pocket and stripped wreck.
    Consider whether those should count as satisfying finds, require clearer
    feedback, or eventually lead to other content.
-   With seven units of room, a ten-unit batch stops without extracting anything. A
    one-unit batch fills the remaining space in seven minutes. The action accepts a
    batch size, but the current draft does not expose a
    [batch-size control](../../../../.plans/tasks/scan-11-fit-mining-batches-to-cargo-space.md).

These are playtest observations and open design choices. The scenarios deliberately
preserve the current behavior so subsequent changes can be compared against it.
