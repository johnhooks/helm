---
status: done
area: navigation
priority: p1
depends_on:
    - datacore-04-store-nodes-stars-and-metadata
    - datacore-05-preserve-pilot-routes-and-pathfinding
---

# Publish complete navigation snapshots atomically

## Problem

An interrupted catalog import or late discovery can leave a valid-looking
digest beside incomplete rows. Loading Settings previously forced a full
refresh and discarded a usable catalog.

## Proposed solution

Use the native repositories in the [navigation loader](../../resources/packages/nav/src/load-navigation.ts)
and [sync actions](../../resources/packages/nav/src/sync.ts). Finish network
requests, decoding, validation and hashing before opening a write
transaction. Recheck saved freshness inside the refresh lock. Verify the
pilot and Origin before replacing data. Reject stale responses that would undo a discovery.

Commit each snapshot with its counts, digest and freshness in one
transaction spanning the affected stores. Advance a local revision for
the affected catalog or pilot graph in that same transaction, including
targeted updates and endpoint repairs. Counts and timestamps alone can
miss a change. Publish only after commit. A failed refresh must leave
the previous data and revision intact.

## Validation

-   Exercise compact cold, unchanged warm, changed digest, missing manifest,
    corrupt or interrupted download and paginated REST fallback. Include
    a failed second page, 403, 500 and retry.
-   Check edge freshness with MySQL and ISO timestamps, targeted discovery
    updates, missing endpoint repair and incomplete local data despite a
    matching digest. Preserve known routes through a catalog replacement.
-   Verify Settings reads metadata only. Manual sync refreshes catalog and
    routes, fetching only missing endpoints. A warm return to the Bridge
    should require only the route freshness check on an unchanged sky.
-   Force a write failure and a pilot switch during sync. Compare the
    previous snapshot, metadata and usable paths after reopening the cache.

## Verification

The catalog and REST suites passed interrupted imports and retries. The
targeted response test switched pilots in flight and verified that
neither cache accepted the late edge.
See the [milestone results](../datacore-indexeddb.md#verification-results).
