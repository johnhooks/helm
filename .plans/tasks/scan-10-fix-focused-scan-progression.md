---
status: active
area: exploration
priority: p1
---

# Fix focused scan progression after the first discovery

Umbrella for [continuous system discovery](../continuous-system-discovery.md).
The milestone tracks SCAN-13 through SCAN-21 and the multiplayer flight.

## Problem

In the original [Sol playtest](../../tests/_data/scenarios/system-scan-playtests/README.md), a VRS Mk I in normal mode finds the only ore pocket after 2 hours. It then spends another 21 hours 25 minutes scanning until power depletion with no possible second finding. Salvage has the same bug after the first wreck. Restarting either search retains the growing power cost.

The original [scan formula](../../docs/system-scanning.md) increases draw with accumulated work. The original [generator](../../src/Helm/Discovery/Systems/Generation/CandidateGenerator.php) supplies exactly one candidate per focus at a fixed threshold. Changing draw alone can only change how long the empty search lasts.

## Proposed solution

Use the [day 100 scenario](../../docs/ideas/system-discoveries.md#arriving-on-day-100)
to verify a single System Scan that advances two searches for one charge. Keep individual rewards
finite. A successful search can reveal an active find unknown to this pilot
or generate a new shared object. An empty system must still offer a path to
the next find. Keep structural survey completion unchanged.

Separate pilot effort from system generation and shared depletion. Preserve
private discovery history and expose current reserves to pilots who know
the deposit. Evaluate generation weights and power costs through playtests
before choosing balance values.

## Acceptance criteria

-   A new pilot arriving after 45 of 50 deposits have been depleted can
    find one of the five active deposits or uncover a new one. Verify that
    neither scan work nor candidate lookup requires replaying the 45.
-   Repeat with all deposits empty and all wrecks stripped. Discover new
    objects without replenishing old ones. Concurrent scans, retries and
    restarts cannot duplicate rewards or reset retained work.
-   After one pilot extracts 30 of 100 units, both discoverers can read
    70 remaining through the Bridge and MCP without rescanning, including
    from another system. At exhaustion both see zero. A third pilot learns
    nothing about the deposit and skips it in future searches.
-   Compare time, energy and yield for first and subsequent finds across
    sensors, seeds, population levels and system richness. Include the
    existing `matrix` and `repeat-focus` playtests. Check that accumulated
    power costs leave continued exploration practical.
