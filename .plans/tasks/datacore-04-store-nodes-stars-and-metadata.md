---
status: ready
area: navigation
priority: p1
depends_on:
  - datacore-03-open-indexeddb-and-preserve-transactions
---

# Store nodes, stars and metadata in IndexedDB

## Problem

The star map currently relies on a SQL join. System details need the
companion stars and their individual coordinates as well. Rebuilding the
shared sky must preserve locally known waypoint endpoints.

## Proposed solution

Implement the node, star and metadata methods behind the Datacore API.
Index the lookups used by the Bridge and preserve the distinction between
shared catalog metadata and per-pilot discovery freshness. Keep the
existing return types, including boolean primary flags and nullable fields.

## Validation

- Exercise single and bulk inserts, duplicate keys, missing rows, empty
  inputs, repeated IDs and requests larger than the old SQL chunk size.
- Compare map rows by ID and coordinates, system details with multiple
  stars, counts, metadata and deterministic ordering with the fixtures.
- Verify clearing systems preserves waypoints, clearing stars leaves nodes
  intact, and a full Origin reset removes stale navigation records.
- Measure map creation and repeated lookups on both catalog sizes.
