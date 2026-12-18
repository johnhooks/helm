---
status: active
area: simulation
priority: p1
depends_on:
    - shiplog-02-identify-newly-charted-passages
---

# Select one story per visit

## Problem

One stay can include several discoveries, interrupted scans and rejected
jump orders. A pilot may leave by a completely different route. Readers
need a story about the work done at the star they are reading about.

## Proposed solution

Have [VisitHistory](../../src/Helm/ShipLog/VisitHistory.php) look back to
the ship’s previous successful transfer, across history pages if needed.
Keep attempts for each origin and target together. Prefer the qualifying
passage with the most attempts, then the most recent completion.

Combine the passage with confirmed firsts, scan discoveries, salvage
and hard-won outcomes. Pair earlier setbacks with the same target or
search focus. Capture one visit when the first leg succeeds. A rejected jump leaves the
visit open. A later leg failure cannot undo the departure. Skip intermediate
stops within a single order.

## Acceptance criteria

-   Mix retries for two targets and two ships. Verify the selected passage,
    attempt count and tie breaker without borrowing facts from another visit.
-   Count a carried waypoint once. Ignore an older visit to the same star.
-   Leave via a familiar route and verify the story belongs to the star left.
    A routine return trip produces no second story.
