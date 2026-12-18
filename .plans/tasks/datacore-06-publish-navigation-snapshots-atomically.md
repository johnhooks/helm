---
status: ready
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

Use the IndexedDB repositories in the [navigation loader](../../resources/packages/nav/src/load-navigation.ts)
and [sync actions](../../resources/packages/nav/src/sync.ts). Validate
responses before writing. Publish related rows, counts, freshness and
digest together. Preserve the previous good state on failure. Check the
current pilot and Origin before accepting a late result.

## Validation

- Exercise compact cold, unchanged warm, changed digest, missing manifest,
  corrupt or interrupted download and paginated REST fallback. Include
  a failed second page, 403, 500 and retry.
- Check edge freshness with MySQL and ISO timestamps, targeted discovery
  updates, missing endpoint repair and incomplete local data despite a
  matching digest. Preserve known routes through a catalog replacement.
- Verify Settings reads metadata only. Manual sync refreshes catalog and
  routes, fetching only missing endpoints. A warm return to the Bridge
  should require only the route freshness check on an unchanged sky.
- Force a write failure and a pilot switch during sync. Compare the
  previous snapshot, metadata and usable paths after reopening the cache.
