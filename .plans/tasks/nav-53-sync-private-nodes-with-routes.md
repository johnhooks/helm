---
status: done
area: navigation
priority: p1
depends_on:
    - nav-50-scope-node-reads-to-pilots
    - nav-52-isolate-private-nodes-in-datacore
---

# Sync private nodes with routes

## Problem

The compact catalog excludes waypoints. Fetching missing edge endpoints alone cannot
restore a discovered location without edges. Unchanged edge freshness can also mask
a change to the pilot’s known nodes.

## Proposed solution

Extend [navigation sync](../../resources/packages/nav/src/sync.ts) to reconcile
private node knowledge independently of the public catalog and edge list. Use the
authorized collection on cold boot, warm checks, manual sync and paged REST
fallback. Keep an unchanged catalog reusable. A position or action can request
hydration but cannot grant access.

Fetch outside transactions. Verify complete authorized endpoints before publishing
edges. Commit related records, counts, metadata and revisions together. Preserve
existing Origin, pilot and stale-response checks.

## Acceptance criteria

-   Restore a known waypoint without an edge, a ship at a waypoint and a route with
    multiple hidden legs on cold and warm starts.
-   Reconcile a node-only discovery, a missed event and a replacement with the same
    count. Explicit sync repairs stale rows even if edge freshness and the catalog
    digest are unchanged.
-   A failed page or missing required endpoint leaves the last complete authorized
    graph usable. Report the failure and support retry.
-   Switch account or Origin during a delayed response. Stale data cannot enter the
    new graph. Verify catalog replacement and fallback produce the same authorized
    node set.

## Verification

Passed 1,395 Vitest tests and 36 Chromium tests plus type checks and lint. Reviewed
both REST contracts, shared paging and transaction boundaries. Tested an isolated
discovery, same-count replacement, incomplete endpoints, recovery, fallback, pilot
switches and stale responses.
