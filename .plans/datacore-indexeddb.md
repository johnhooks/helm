# Share Datacore across tabs with native IndexedDB

Implemented locally on `feat/datacore-indexeddb`. A pilot can open two Bridges and
Settings on the same site in one browser profile. Discovering a route in either
Bridge updates both maps, route previews and the count in Settings without a reload.
Closing the first tab leaves the others usable. See the
[storage design](../docs/ideas/datacore-indexeddb.md).

## Scope

Keep the
[Datacore repository contract](../resources/packages/datacore/src/types.ts), the
WordPress navigation store and the [compact catalog](../docs/dev/star-catalog.md).
Use the browser's IndexedDB API directly inside `@helm/datacore`. Limit shared
helpers to connection lifecycle, typed requests and transaction completion. Keep
queries in the existing repositories. Add no runtime storage library. The navigation
store owns screen state. WordPress remains authoritative for gameplay, identity and
permissions. Keep the public map, REST endpoints, live transports and server data
unchanged.

Give each tab its own connection to the same site and Origin database. Share the
catalog and isolate each pilot's routes. Coordinate refreshes with Web Locks and
signal committed changes through BroadcastChannel. Each tab keeps its own camera and
selection. Active tabs reread changed data after a commit. Suspended tabs catch up
from saved revisions on resume. If shared storage fails, report the error and allow
a retry. Never silently switch a tab to an independent database.

The browser cache can be rebuilt. On first use after upgrading, hydrate IndexedDB
from the Origin through the existing authenticated sync. Leave the old OPFS files
alone. Never clear unrelated site storage. A direct Settings visit must remain
read-only, including on a fresh browser.

## Delivery order

1. [Capture behavior and reproduce the split between tabs](tasks/datacore-02-capture-storage-contract-and-baseline.md).
2. [Prove native transaction behavior](tasks/datacore-03-open-indexeddb-and-preserve-transactions.md)
   with explicit transaction repositories and whole-transaction rollback.
3. Implement
   [systems, stars and metadata](tasks/datacore-04-store-nodes-stars-and-metadata.md)
   and
   [pilot routes and pathfinding](tasks/datacore-05-preserve-pilot-routes-and-pathfinding.md).
4. [Publish complete navigation snapshots](tasks/datacore-06-publish-navigation-snapshots-atomically.md).
5. [Share updates across tabs](tasks/datacore-01-share-persistent-cache-across-tabs.md).
6. [Switch the shipped plugin and remove SQLite](tasks/datacore-07-retire-sqlite-and-worker-assets.md).
7. [Verify cross-tab consistency and recovery](tasks/datacore-08-verify-indexeddb-parity-and-recovery.md).

## Evidence required

Use `07aecb7` as the SQLite reference. The preflight run passed 1,427 Vitest tests
and 37 Playwright tests. A passing test count alone cannot establish parity. Map
each existing test to a retained assertion, a replacement covering the same outcome,
or a retired SQLite implementation detail with a reason.

| Area                        | What must remain true                                                                                                                                         |
| --------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Repository reads and writes | IDs, types, order, nulls, counts, duplicate handling, bulk writes and clearing match the reference.                                                           |
| Transactions                | Use the supplied repositories for every operation in a write. Failed requests and callback errors abort the active transaction. Readers see complete commits. |
| Map and navigation          | Primary stars use system coordinates. Companion details, waypoint positions and shortest known paths survive reloads.                                         |
| Catalog and route sync      | Warm visits reuse the catalog. A discovery updates only the affected graph. Failed imports leave the previous snapshot usable.                                |
| Isolation                   | Changing pilot or Origin, including during a pending sync, cannot expose another pilot's routes or accept stale results.                                      |
| Concurrent tabs             | Two cold Bridges share a successful catalog download. Settings reads committed metadata without fetching the map. No tab holds the disk for its lifetime.     |
| Failure and recovery        | Interrupted writes, denied storage, stale builds and failed requests produce useful diagnostics. A retry can restore a usable map.                            |
| Release                     | The plugin builds and runs without SQLite assets. Existing users can upgrade without changing ship or action data.                                            |

The decisive test runs two Bridges and Settings in one browser context. Deliver a
discovery to only one Bridge. Verify the other Bridge can plot the new route and
Settings reflects the change without either tab receiving its own server event.
Repeat in the opposite direction. Verify a suspended tab catches up even if it
missed the notification. Keep catalog performance work in
[nav-46](tasks/nav-46-verify-star-catalog-loading-and-recovery.md).

## Verification results

Tested on Chromium 145.0.7632.6 against the SQLite reference at `07aecb7` and the
native IndexedDB working tree. The
[cross-tab test](../tests-e2e/datacore-tabs.spec.ts) reproduced a stale preview in
the original writer, zero edges in the second Bridge and an empty Settings count.
With IndexedDB both stores followed the same discoveries, including a changed
distance with the same edge count and discovery timestamp.

Three review regressions failed before the fixes and passed afterward. A delayed
graph read cannot restore a previous pilot's routes. Settings keeps a committed
discovery if a concurrent manual refresh fails. The writing Bridge reads the graph
once and updates its store before the discovery action resolves.

| Previous coverage                                    | Current check                                                                                                                                                                                                                                                                                         |
| ---------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Worker initialization, termination and OPFS leases   | [Client tests](../resources/packages/datacore/src/client.test.ts) cover denied opens, error causes, reopening and Origin separation. Browser tests cover two connections, schema changes, old files and missed signals. Worker messages and temporary lease fallback were removed with their runtime. |
| SQL strings, row conversion and raw database helpers | [Repository cases](../tests-e2e/datacore.spec.ts) and [contract cases](../tests-e2e/datacore-contract.spec.ts) exercise returned data, the primary-star join, bulk operations and clearing. No public method accepts SQL.                                                                             |
| Savepoints and worker errors                         | No production caller used nested transactions. Replaced the SQLite savepoint cases with explicit scope, read-your-writes, expired repositories, duplicate keys, concurrent writes and late aborts.                                                                                                    |
| Edge queries and caching                             | [Route tests](../resources/packages/datacore/src/user-edges.test.ts) exercise pilot keys, both indexed directions, ordered neighbors and lazy shortest paths. [Catalog](../tests-e2e/catalog.spec.ts) and [paged REST](../tests-e2e/cache.spec.ts) exercise replacement, repair and retry.            |

The final runs passed 1,392 Vitest tests, 51 Playwright tests and 1,077 WordPress
tests. TypeScript, ESLint, PHPStan, PHPCS and the production build passed. A clean
release build and ZIP inspection confirmed the absence of the SQLite worker, WASM
and runtime database libraries. Webpack still warns about the existing large
application chunk.

For the authenticated check, Playwright supplied the built scripts and a test
namespace to the local stack without changing its checkout. Opening Settings issued
no map requests. Two Bridges loaded 3,679 primary stars with one catalog request.
After selecting Proxima Centauri, a simulated WebSocket discovery in one Bridge
updated both cached previews and Settings. A simulated Heartbeat update in the other
Bridge changed both distances again. Closing the original writer and syncing from
Settings restored the server graph. No gameplay records were written.

A simulated jump retained both waypoints and its remaining path on reload. Direct
Timeline entry and Back returned to a usable map. The anonymous homepage rendered
without Datacore. Browser checks used Chromium only. Tests used injected discovery
events and edge responses. No live scan was started. Older OPFS files remain on
disk.
