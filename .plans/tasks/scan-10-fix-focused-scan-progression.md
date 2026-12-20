---
status: done
area: exploration
priority: p1
---

# Keep System Scan productive after the first discovery

Umbrella for [continuous system discovery](../continuous-system-discovery.md). The
milestone tracks SCAN-13 through SCAN-21 and the multiplayer flight.

## Problem

In the original
[Sol playtest](../../tests/_data/scenarios/system-scan-playtests/README.md) a VRS Mk
I found the only ore pocket in two hours. The pilot could then spend over 21 more
hours scanning with no chance of another find. The same limit applied to wrecks.
Restarting retained the rising power cost.

## Solution

One [System Scan](../../docs/system-scanning.md) advances Prospecting and Wreck
hunting for a single power draw. Pilots keep their progress in each system when they
stop or run out of power. A sustained scan can run until manually stopped. System
Survey still ends when the chart is complete.

Each search can reveal an active shared target unknown to the pilot or generate
another finite one. Mining and salvage change the shared supply and the acting
pilot's saved reading. Travel leaves observations intact. The Timeline preserves
each original finding.

## Acceptance criteria

-   A new pilot arriving after 45 of 50 deposits have been depleted can find one of
    the five active deposits or uncover a new one. Verify that neither scan work nor
    candidate lookup requires replaying the 45.
-   Repeat with all deposits empty and all wrecks stripped. Discover new objects
    without replenishing old ones. Concurrent scans, retries and restarts cannot
    duplicate rewards or reset retained work.
-   After one pilot extracts 30 of 100 units, that pilot sees 70 in the Bridge and
    MCP. A second discoverer still sees 100, locally and remotely. At exhaustion
    only the miner records zero. A third pilot learns nothing about the deposit and
    skips it in future searches.
-   Compare time, energy and yield for first and subsequent finds across sensors,
    seeds, population levels and system richness. Include the existing `matrix` and
    `repeat-focus` playtests. Check that accumulated power costs leave continued
    exploration practical.

## Verification

-   [Active supply](scan-15-track-active-system-supply.md#verification) and the
    [day 100 flight](../continuous-system-discovery.md#day-100-flight) cover both
    possible first finds, the empty pool, the 100-unit example and a generated
    deposit. A third pilot continued searching without learning of the exhausted
    target.
-   [Independent workers](scan-17-verify-concurrent-discovery-and-recovery.md#verification)
    and the flight covered locking, rollback, lease expiry and single ownership. No
    depleted deposit or stripped wreck was replenished.
-   The
    [balance trials](../../tests/_data/scenarios/system-scan-playtests/balance.md)
    compared costs, yields and competition across 90 systems. The
    [closing replay](../continuous-system-discovery.md#closing-replay) checked the
    original failure case with the selected settings.
