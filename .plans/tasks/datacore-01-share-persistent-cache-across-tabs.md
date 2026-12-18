---
status: ready
area: navigation
priority: p1
depends_on:
  - datacore-06-publish-navigation-snapshots-atomically
---

# Share the persistent Datacore cache across tabs

## Problem

The first Bridge holds exclusive OPFS handles. Additional tabs currently
use temporary databases, repeat downloads and lose their changes on close.
Settings in another tab cannot read the saved map. The original crash and
the memory fallback explain why simply removing the lock is unsafe.

## Proposed solution

Use the [IndexedDB milestone](../datacore-indexeddb.md) to give every tab
a connection to the same persistent cache. This supersedes the original
SharedWorker proposal. Coordinate refreshes across tabs and recheck
freshness after waiting. Separate download coordination from database
transactions. Observe committed changes and update the existing WordPress
store, including cached paths, adjacency and counts. Recheck metadata on
resume. Keep player-specific records scoped to the authenticated pilot.

## Validation

- Start two cold Bridges together. Count one successful catalog download
  and verify both maps and route queries. Open Settings concurrently and
  assert that it needs no map requests.
- Discover a connection, manually sync and change the catalog in different
  tabs. Check both stores and Settings without reloading. Include a stale
  response racing a newer discovery and a duplicate live event.
- Close or suspend the syncing tab, reload either tab, resume a stale tab
  and change accounts. No surviving tab should hang, leak another pilot's
  records or require a reload to recover access to committed data.
- Verify cleanup of observers on close and behavior with a schema upgrade,
  an older open tab and unavailable persistent storage.
