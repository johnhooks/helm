---
status: draft
area: navigation
priority: p1
depends_on:
    - nav-48-record-endpoints-with-edge-discoveries
---

# Preserve existing waypoint knowledge

## Problem

Applying hidden visibility to an established Origin could strand ships
between systems or break access to a pilot’s existing routes.

## Proposed solution

During the [schema upgrade](../../src/Helm/Database/Provider.php), populate
knowledge from each pilot’s discovered edges and the actual positions of
their ships. Keep active travel along already authorized legs usable.
Use the earliest supported discovery time where available and document
how to date a position with no prior edge record.

Limit the work to trusted Origin records. Global waypoint existence,
a cached browser row, a guessed target and another pilot’s history are
insufficient evidence. Preserve the original shared node and edge IDs.

## Acceptance criteria

-   Exercise an existing Origin with two pilots, overlapping routes, an
    occupied waypoint with no edge and an active multi-leg jump.
-   Check the exact grants for each pilot. An unrelated pilot gains none.
    New installations start with no private knowledge.
-   Rerunning initialization preserves timestamps and row counts.
    Surface failures before marking the upgrade complete. Never fall
    back to exposing all waypoints.
