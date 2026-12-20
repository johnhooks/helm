---
status: done
area: navigation
priority: p1
depends_on:
    - datacore-06-publish-navigation-snapshots-atomically
---

# Coordinate Datacore refreshes and updates across tabs

## Problem

The first Bridge holds exclusive OPFS handles. Additional tabs currently
use temporary databases, repeat downloads and lose their changes on close.
Settings in another tab cannot read the saved map. The original crash and
the memory fallback explain why simply removing the lock is unsafe.

## Proposed solution

Give each tab a connection to the same [native database](../datacore-indexeddb.md).
Use a Web Lock for the duration of a refresh. Recheck saved freshness
after acquiring the lock so a waiting Bridge can reuse the first import.
Keep database transactions short and separate from the download.

After commit, refresh the writing tab directly and signal other tabs
through BroadcastChannel. Send a change signal on the database channel.
Subscribe before the initial read so a commit during startup is visible.
Receiving tabs reread committed data for their site, Origin and pilot.
Invalidate cached paths, adjacency and counts in the WordPress store.
Keep camera and selection local. Discard late reads of older revisions.
Recheck persisted revisions on focus and resume to catch missed signals.
Settings reads metadata until the pilot explicitly requests a sync.

## Validation

-   Start two cold Bridges together. Count one successful catalog download
    and verify both maps and route queries. Open Settings concurrently and
    assert that it needs no map requests.
-   Deliver a discovery to just one Bridge. The other must update its map
    and a previously cached path without a server event or reload. Check
    Settings and repeat with the other Bridge as writer.
-   Trigger manual sync from Settings. Verify both Bridges see a replacement
    with unchanged counts. Race a stale response against a newer discovery
    and deliver duplicate notifications. The newest committed data wins.
-   Suppress a notification while a tab is hidden. Restore it and verify
    the rendered map and cached paths catch up without manual sync.
-   Close or suspend the syncing tab, reload either tab, resume a stale tab
    and change accounts. No surviving tab should hang, leak another pilot's
    records or require a reload to recover access to committed data.
-   Verify listener cleanup and schema upgrades with an older tab open.
    Deny storage and verify a visible error and retry without a private
    in-memory fallback.

## Verification

Two Bridges and Settings shared discoveries in both directions. A tab
that missed a broadcast caught up on focus. Closing the first writer
left manual sync usable.
See the [milestone results](../datacore-indexeddb.md#verification-results).
