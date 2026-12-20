---
status: done
area: navigation
priority: p1
depends_on:
    - datacore-03-open-indexeddb-and-preserve-transactions
---

# Store the catalog and metadata in native object stores

## Problem

The star map currently relies on a SQL join. System details need the
companion stars and their individual coordinates as well. Rebuilding the
shared sky must preserve locally known waypoint endpoints.

## Proposed solution

Store nodes and stars by ID. Index node type for counts and system
replacement, and `node_id` for companion lookups. Read both stores in
one consistent snapshot and match primary stars to system positions in
memory. Preserve boolean `is_primary` values and nullable fields.

Batch native insert requests in a single transaction so duplicate keys
cannot leave a partial import. Keep catalog identity and counts in the
Origin's metadata store. Scope discovery freshness to the pilot.

## Validation

-   Exercise single and bulk inserts, duplicate keys, missing rows, empty
    inputs, repeated IDs and requests larger than the old SQL chunk size.
-   Compare map rows by ID and coordinates, system details with multiple
    stars, counts, metadata and deterministic ordering with the fixtures.
-   Verify clearing systems preserves waypoints, clearing stars leaves nodes
    intact, and a full Origin reset removes stale navigation records.
-   Replace a catalog through one connection. Check that another open
    connection reads the new coordinates and metadata together, including
    a replacement with the same number of stars.

## Verification

Browser fixtures verified bulk reads, missing IDs, companion stars,
system coordinates, nullable measurements and waypoint preservation.
See the [milestone results](../datacore-indexeddb.md#verification-results).
