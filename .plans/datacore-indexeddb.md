# Replace browser SQLite with IndexedDB

Planned. Use Dexie inside `@helm/datacore`. A pilot should be able to open
two Bridges and Settings, discover a route in one tab and see the same
map and route count in the others. Closing any tab should leave the rest
usable. See the [storage comparison](../docs/ideas/datacore-indexeddb.md).

## Scope

Keep the [Datacore repository contract](../resources/packages/datacore/src/types.ts),
the WordPress navigation store and the [compact catalog](../docs/dev/star-catalog.md).
Dexie owns browser persistence. The navigation store owns screen state.
WordPress remains authoritative for gameplay, identity and permissions.
Keep the public map, REST endpoints, live transports and server data unchanged.

The browser cache can be rebuilt. On first use after upgrading, hydrate
IndexedDB from the Origin through the existing authenticated sync. Leave
the old OPFS files alone. Never clear unrelated site storage. A direct
Settings visit must remain read-only, including on a fresh browser.

## Delivery order

1. [Capture SQLite behavior and performance](tasks/datacore-02-capture-storage-contract-and-baseline.md).
2. [Open IndexedDB and preserve transactions](tasks/datacore-03-open-indexeddb-and-preserve-transactions.md).
3. Implement [systems, stars and metadata](tasks/datacore-04-store-nodes-stars-and-metadata.md)
   and [pilot routes and pathfinding](tasks/datacore-05-preserve-pilot-routes-and-pathfinding.md).
4. [Publish complete navigation snapshots](tasks/datacore-06-publish-navigation-snapshots-atomically.md).
5. [Share updates across tabs](tasks/datacore-01-share-persistent-cache-across-tabs.md).
6. [Switch the shipped plugin and remove SQLite](tasks/datacore-07-retire-sqlite-and-worker-assets.md).
7. [Verify the release against the baseline](tasks/datacore-08-verify-indexeddb-parity-and-recovery.md).

## Evidence required

Use the commit introducing this milestone as the SQLite reference. The preflight run
passed 1,427 Vitest tests and 37 Playwright tests. A passing test count
alone cannot establish parity. Map each existing test to a retained
assertion, a replacement covering the same outcome, or a retired
SQLite implementation detail with a reason.

| Area | What must remain true |
| --- | --- |
| Repository reads and writes | IDs, types, order, nulls, counts, duplicate handling, bulk writes and clearing match the reference. |
| Transactions | Readers see complete commits. An uncaught failure rolls everything back. A caught inner failure rolls back only its own changes. |
| Map and navigation | Primary stars use system coordinates. Companion details, waypoint positions and shortest known paths survive reloads. |
| Catalog and route sync | Warm visits reuse the catalog. A discovery updates only the affected graph. Failed imports leave the previous snapshot usable. |
| Isolation | Changing pilot or Origin, including during a pending sync, cannot expose another pilot's routes or accept stale results. |
| Concurrent tabs | Two cold Bridges share a successful catalog download. Settings reads committed metadata without fetching the map. No tab holds the disk for its lifetime. |
| Failure and recovery | Interrupted writes, denied storage, stale builds and failed requests produce useful diagnostics. A retry can restore a usable map. |
| Release | The plugin builds and runs without SQLite assets. Existing users can upgrade without changing ship or action data. |

Record cold and warm interaction times, request counts, memory and
bundle sizes alongside the [catalog measurements](../docs/dev/star-catalog.md#integrated-browser-measurements).
Coordinate larger-sky runs with [nav-46](tasks/nav-46-verify-star-catalog-loading-and-recovery.md).
Document any regression and its cause before declaring the milestone complete.
