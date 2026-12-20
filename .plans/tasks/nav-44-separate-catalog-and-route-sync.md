---
status: done
area: navigation
priority: p2
depends_on:
    - nav-40-define-star-catalog-wire-format
---

# Separate catalog and route sync

## Problem

The current full sync clears stars, nodes and user edges together. A
static catalog omits waypoints. Replacing all nodes would break routes
that pass through them and could strand a pilot between systems.

The [loading baseline](nav-39-investigate-progressive-star-map-loading.md)
also exposed a redundant warm fetch. The edge freshness header uses ISO
8601 UTC while edge rows use MySQL UTC timestamps. The client caches the
latest row value and compares the two strings literally. The same instant
therefore triggers a full edge GET after a successful HEAD.

## Proposed solution

Keep the shared system and star snapshot distinct from authorized
waypoints and user edges in Datacore. Preserve the existing edge freshness
checks and fetch missing endpoints for known edges, current ship position
and active routes. Respect pilot changes on the same browser. Never infer
a discovery from a shared system or a missing endpoint.

Compare the same representation on both sides without changing REST
responses. Cover existing cached values, empty edge lists and a genuine
change with an unchanged count. A warm visit with unchanged routes should
only check freshness.

Keep updates atomic. Verify migration from the current cache, catalog
replacement with unchanged edges, newly discovered waypoints, a removed
endpoint and rollback after a failed write. Exercise a mid-jump reload
and a route with multiple waypoints using the existing query interfaces.

## Progress

The warm sync compares MySQL and ISO UTC timestamps at second precision.
The [browser cache test](../../tests-e2e/cache.spec.ts) reopened OPFS
and observed only HEAD for unchanged discoveries. Route refresh now
checks cached endpoints in one batch and rejects missing endpoints
before replacing the existing graph.

The [catalog tests](../../tests-e2e/catalog.spec.ts) cover a paged cache,
pilot changes, shared sky replacement, missing local rows, an Origin
change and failed writes. The Bridge also handled a simulated running
jump with two waypoints on cold and warm visits. Position hydration does
not add an edge. Private node access remains [nav-11](nav-11-enforce-waypoint-visibility.md).
