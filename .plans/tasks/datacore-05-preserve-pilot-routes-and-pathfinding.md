---
status: ready
area: navigation
priority: p1
depends_on:
  - datacore-03-open-indexeddb-and-preserve-transactions
---

# Preserve pilot routes and pathfinding in IndexedDB

## Problem

An edge is undirected and known to one pilot. An endpoint or a ship
position alone never grants a connection. SQL currently handles endpoint
lookups, ordering and filtering before TypeScript calculates a path.

## Proposed solution

Keep the [route contract](../../resources/packages/datacore/src/user-edges.test.ts)
and the existing shortest-distance behavior. Scope edge identity and
queries by pilot and Origin. Provide efficient lookups from either
endpoint. Avoid rebuilding unrelated chart components for a local query.

## Validation

- Match idempotent upserts, scoped clears, existence checks, ascending
  discovery time with ID tie breaks and distinct ordered neighbors.
- Check identical endpoints, direct and reverse edges, unreachable targets,
  cycles, equal-cost alternatives and a longer path with fewer hops.
  Compare node IDs, edge IDs, total distance and next hop through waypoints.
- Use two pilots with overlapping edge IDs and two Origins. Switch during
  a pending read and verify the selected pilot's graph stays isolated.
