---
status: done
area: navigation
priority: p1
depends_on:
    - datacore-03-open-indexeddb-and-preserve-transactions
---

# Index pilot routes and preserve pathfinding

## Problem

An edge is undirected and known to one pilot. An endpoint or a ship
position alone never grants a connection. SQL currently handles endpoint
lookups, ordering and filtering before TypeScript calculates a path.

## Proposed solution

Keep the [route contract](../../resources/packages/datacore/src/user-edges.test.ts)
and existing TypeScript shortest-distance algorithm. Key each edge by
pilot and edge ID in the Origin database. Use compound indexes pairing
the pilot with each endpoint. Merge and deduplicate both directions,
preserving discovery time and ID order. Fetch adjacent edges as the path
search visits nodes. Keep pilot data out of shared catalog records.

## Validation

-   Match idempotent upserts, scoped clears, existence checks, ascending
    discovery time with ID tie breaks and distinct ordered neighbors.
-   Check identical endpoints, direct and reverse edges, unreachable targets,
    cycles, equal-cost alternatives and a longer path with fewer hops.
    Compare node IDs, edge IDs, total distance and next hop through waypoints.
    Verify a local lookup avoids scanning every pilot's routes.
-   Use two pilots with overlapping edge IDs and two Origins. Switch during
    a pending read and verify the selected pilot's graph stays isolated.

## Verification

Repository tests verified scoped upserts, lazy indexed traversal in both
directions and path order. Browser cases exercised route recovery
through two waypoints.
See the [milestone results](../datacore-indexeddb.md#verification-results).
