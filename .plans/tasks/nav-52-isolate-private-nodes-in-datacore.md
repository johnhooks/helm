---
status: done
area: navigation
priority: p1
depends_on:
    - nav-47-store-node-discoveries-per-pilot
---

# Isolate private nodes in Datacore

## Problem

[IndexedDB](../../resources/packages/datacore/src/db.ts) scopes edges by
user but keys all nodes by ID. A second pilot on the same browser can
inherit waypoint coordinates and counts from the previous account.

## Proposed solution

Keep one shared public catalog per site and Origin. Scope hidden rows,
lookups, counts, freshness and revisions to the pilot. Make all Datacore
reads, including joins and pathfinding, respect the same boundary. Keep
the existing explicit transaction repositories and native IndexedDB.

Recreate the cache from scratch so old global waypoint rows cannot count as
anyone’s discoveries. Reset dependent state that needs to be fetched
again. Leave unrelated site storage alone.

## Acceptance criteria

-   One browser database can contain two pilots’ overlapping and disjoint
    discoveries. Switching users changes lookups and counts immediately.
    Clearing one pilot’s knowledge leaves the other pilot’s graph usable.
-   Rebuild a populated cache with untrusted waypoints. No old row or
    stale revision can authorize a hidden location. Exercise a second
    open tab, a blocked rebuild and retry.
-   Catalog replacement preserves authorized private data. A failed
    transaction exposes no half-written graph.
-   Cover lookup by ID, type, totals and both endpoint directions in
    repository tests and a real browser.

## Verification

Passed 152 focused Vitest tests and 22 Chromium tests, type checks and lint. Reviewed scoped repositories, rollback, star joins and observer revisions. Tested a blocked rebuild and retry against an obsolete cache with unrelated storage.
