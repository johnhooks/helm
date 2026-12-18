---
status: ready
area: testing
priority: p1
---

# Capture the Datacore contract and SQLite baseline

## Problem

Some tests currently assert SQL strings, worker messages and OPFS lock
ownership. A new backend could pass a rewritten suite while losing a
behavior callers rely on.

## Proposed solution

Use the [milestone baseline](../datacore-indexeddb.md#evidence-required)
to inventory every public method and caller. Run the same repository
fixtures against SQLite and the replacement during development. Separate
query results, error contracts and transaction guarantees from driver
mechanics. Keep the fixtures after the old driver is retired.

## Contract inventory

Start from the [public interface](../../resources/packages/datacore/src/types.ts)
at the milestone baseline. Compare these outcomes with identical inputs.

| API | Checks |
| --- | --- |
| `createDatacore`, `storage`, `close` | Successful startup, accurate storage diagnostics, failed open, pending work on close and persistence across reopen. Replace the temporary second-tab expectation with shared reads. |
| `insertNode`, `insertNodes`, `getNode`, `getNodes` | ID uniqueness, missing IDs, duplicates, empty lists, coordinates, nullable timestamps and bulk lookups. |
| `clearSystems`, `clearNodes`, `getNodeCounts` | Distinguish clearing systems from clearing all nodes. Verify totals and waypoint counts. |
| `insertStar`, `insertStars`, `getStarMap`, `getStarsAtNode`, `clearStars` | Primary flag type, missing parent nodes, companion positions, nullable measurements and map rows joined to system coordinates. |
| `insertUserEdge`, `insertUserEdges`, `clearUserEdges` | Idempotent upserts by pilot and ID, changed endpoints, empty batches and pilot-scoped clearing. |
| `getUserEdges`, `getUserEdgesAtNode`, `hasUserEdgesAtNode` | Both endpoint directions, discovery order and isolation between users sharing an edge ID. |
| `getConnectedNodeIds`, `hasDirectEdgeBetween`, `findKnownPath` | Ordered distinct neighbors, reversed edges, reachability, ordered paths, total distance, next hop and lazy exploration of adjacent edges. |
| `getMeta`, `setMeta`, `resetNavigation` | Absent keys, shared catalog identity, per-pilot freshness and full Origin reset. |
| `transaction` | Callback value, committed reads, outer rollback, nested success, caught inner failure and outer failure after inner success. |

## Validation

- Cover the [client](../../resources/packages/datacore/src/client.test.ts),
  [database](../../resources/packages/datacore/src/db.test.ts), storage,
  edge and navigation suites. Record the equivalent check for each test
  that must move or change.
- Run the [browser transaction cases](../../tests-e2e/datacore.spec.ts),
  [paged cache](../../tests-e2e/cache.spec.ts) and
  [compact catalog](../../tests-e2e/catalog.spec.ts) against the reference.
- Record the seed, browser, build, network profile and repeated cold and
  warm timings. Include a second tab, a direct Timeline visit, a known
  multi-leg route and a failed sync. Save request counts and sizes.
