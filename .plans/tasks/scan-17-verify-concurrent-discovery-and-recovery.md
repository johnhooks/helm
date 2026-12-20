---
status: done
area: testing
priority: p1
depends_on:
    - scan-16-resolve-continuous-focused-searches
---

# Verify concurrent discoveries and recovery

Part of [continuous system discovery](../continuous-system-discovery.md).

## Problem

A scan can select a deposit just as another ship takes its final units. A concurrent
search or a retried worker can also attempt to materialize the same find twice.

## Proposed solution

Prove the discovery and recovery rules using independent database sessions and the
existing action worker. Follow the
[database lock order](../../docs/dev/database-locking.md). Retain regression
coverage for the actual checkpoints and final inventory.

## Acceptance criteria

-   Race two first finds in one system. Use a second test ship to simulate
    concurrent writes for one pilot. Verify unique world objects, one observation
    per pilot and object, and no lost work.
-   Race a discovery with the last extraction and with recovery of the last module.
    Whichever commits first determines availability. Never award an item twice.
-   Inject a failed write and retry the same checkpoint. Repeat after a claim
    takeover. Verify charges, work, generated identities, cargo and action results
    agree.
-   Document observed database behavior separately from the simulator's sequential
    contention scenario.

## Verification

The [worker checks](../continuous-system-discovery.md#combined-scan-verification)
covered two salvage actions competing for one module, independent inserts in
unrelated systems and rollback after an injected wreck registration timeout. The
retry recorded one discovery. These cases used seeded targets or a forced failure.

### Independent workers

Ran separate WordPress CLI processes on MariaDB 10.6.20 under repeatable read. Each
called
[ActionProcessor::processReady(1)](../../src/Helm/ShipLink/ActionProcessor.php).
Aligned deadlines with the test clock, paused the first worker before checkpoint
commit and checked the second connection's pending `FOR UPDATE` in the process list
before releasing the first. Repeated six cases three times each in separate systems.
All 18 overlaps completed without retries.

| Competing actions                             | Observed result                                                                                                                                                   |
| --------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| First scans by different pilots               | Both snapshots saw empty supply. Each kind received distinct generation indices 1 and 2. Each pilot recorded only their two finds.                                |
| Concurrent scans in the two-ship test fixture | Both ships contributed five minutes of work and paid for one interval each. The pilot crossed each threshold once and knew one deposit and one wreck.             |
| Discovery before final mining or salvage      | The scanner recorded seven units or the original sensor. The other ship took exactly those units or that inventory instance. The observation remained historical. |
| Final mining or salvage before discovery      | The scanner rechecked the spent target under lock and generated a new one in the same checkpoint. The pilot learned nothing about the spent target.               |

First finds used thresholds of 0.01 study hours. Recovery races used pilot IDs whose
seeded choice selected the shared target. These fixtures exercise specific orderings
and do not measure their frequency in play.

### Failed writes and lease expiry

Injected a database error during wreck registration after the deposit write, and
separately while saving completed mining and salvage actions after inventory
changed. Repeated each with the original process paused after rollback but before
recording its retry. A replacement claimed the action 301 seconds later on the test
clock and encountered the same fault. The old worker could not overwrite the
replacement's retry.

Before retry, the failed checkpoint left no new observations, allocated indices,
work or cargo. The retry ran 60 seconds after failure. A delayed scan caught up two
due intervals after takeover, charged for exactly those intervals and allocated
index 1 once per kind. Recovery delivered seven units for 2 MJ or the original
module for 3 MJ once, including after takeover.

The
[WordPress regressions](../../tests/Wpunit/Discovery/Systems/SystemActionsTest.php)
retain checks for shared pilot progress, deterministic keys on retry, rollback after
transfer and final ownership. The
[simulation tests](../../tests/Wpunit/Simulation/SystemDiscoveryTest.php) process
competing actions sequentially. The independent process barriers and clock controls
above were disposable fixtures. The full Slic suite passed 1,168 tests with 12,316
assertions. PHPStan and PHPCS passed.
