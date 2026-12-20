---
status: done
area: testing
priority: p1
---

# Capture Datacore behavior and reproduce tab divergence

## Problem

Some tests currently assert SQL strings, worker messages and OPFS lock
ownership. A new backend could pass a rewritten suite while losing a
behavior callers rely on.

## Proposed solution

Use the [milestone baseline](../datacore-indexeddb.md#evidence-required)
to inventory every public method and caller. Run the same repository
fixtures against SQLite at `07aecb7` and native IndexedDB in separate
builds. Preserve assertions about results, errors and transaction behavior.
Replace worker and disk lease checks with browser cases for shared reads,
connection upgrades and interrupted writes. Keep the fixtures after cutover.

## Contract inventory

Start from the [public interface](../../resources/packages/datacore/src/types.ts)
at the milestone baseline. Compare these outcomes with identical inputs.

| API                                                                       | Checks                                                                                                                                                                              |
| ------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `createDatacore`, `storage`, `close`                                      | Successful startup, accurate storage diagnostics, failed open, pending work on close and persistence across reopen. Replace the temporary second-tab expectation with shared reads. |
| `insertNode`, `insertNodes`, `getNode`, `getNodes`                        | ID uniqueness, missing IDs, duplicates, empty lists, coordinates, nullable timestamps and bulk lookups.                                                                             |
| `clearSystems`, `clearNodes`, `getNodeCounts`                             | Distinguish clearing systems from clearing all nodes. Verify totals and waypoint counts.                                                                                            |
| `insertStar`, `insertStars`, `getStarMap`, `getStarsAtNode`, `clearStars` | Primary flag type, missing parent nodes, companion positions, nullable measurements and map rows joined to system coordinates.                                                      |
| `insertUserEdge`, `insertUserEdges`, `clearUserEdges`                     | Idempotent upserts by pilot and ID, changed endpoints, empty batches and pilot-scoped clearing.                                                                                     |
| `getUserEdges`, `getUserEdgesAtNode`, `hasUserEdgesAtNode`                | Both endpoint directions, discovery order and isolation between users sharing an edge ID.                                                                                           |
| `getConnectedNodeIds`, `hasDirectEdgeBetween`, `findKnownPath`            | Ordered distinct neighbors, reversed edges, reachability, ordered paths, total distance, next hop and lazy exploration of adjacent edges.                                           |
| `getMeta`, `setMeta`, `resetNavigation`                                   | Absent keys, shared catalog identity, per-pilot freshness and full Origin reset.                                                                                                    |
| `transaction`                                                             | Callback value, explicit repository scope, committed reads and atomic rollback. SQLite-only nesting is retired.                                                                     |

## Validation

-   Cover the [client](../../resources/packages/datacore/src/client.test.ts),
    `db.test.ts`, storage, edge and navigation suites at the reference
    commit. Record the equivalent check for each test that must move or
    change.
-   Run the [browser transaction cases](../../tests-e2e/datacore.spec.ts),
    [paged cache](../../tests-e2e/cache.spec.ts) and
    [compact catalog](../../tests-e2e/catalog.spec.ts) against the reference.
-   Open two Bridges and Settings in one browser context. Reproduce the
    split cache on SQLite by updating one Bridge and checking the other
    map, a cached route preview and the count in Settings. Use this as the
    regression scenario for [shared storage](datacore-01-share-persistent-cache-across-tabs.md).
-   Preserve single-tab coverage of direct Timeline visits, a known
    multi-leg route and a failed sync.

## SQLite reproduction

On `07aecb7`, the Playwright test in `tests-e2e/datacore-tabs.spec.ts`
opened two Bridges and Settings in one Chromium context. A discovery
delivered to one Bridge left that tab with one edge and a stale cached
path. The other Bridge still had zero edges, Settings had no count and
both Bridges had downloaded the catalog independently.

## Verification

Kept the 27 public Datacore members under test. The milestone maps
retired driver assertions to repository and browser outcomes.
See the [milestone results](../datacore-indexeddb.md#verification-results).
