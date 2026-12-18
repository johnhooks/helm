# Share Datacore across tabs with IndexedDB

Open the Bridge in one tab and Settings in another. Settings should show
the same saved catalog and the current pilot's route count without
downloading the map. If the pilot discovers a connection in the Bridge,
Settings should update. Closing either tab should leave the other usable.

**Decision.** The [IndexedDB milestone](../../.plans/datacore-indexeddb.md)
selects Dexie directly. Keep the Datacore interface and compare its
behavior and performance with the shipped SQLite backend. The alternatives
below explain what we considered for [datacore-01](../../.plans/tasks/datacore-01-share-persistent-cache-across-tabs.md).

## Why the second tab loses the map

Each tab starts a [dedicated SQLite worker](../../resources/packages/datacore/src/worker.ts).
The current file system holds exclusive handles to the browser's
origin-private file system (OPFS). [Datacore](../../resources/packages/datacore/src/storage.ts)
gives one worker the disk lease. Other tabs get independent in-memory
databases. A second Bridge downloads its own copy. Settings reads local
metadata on demand, so it sees no saved map in that temporary database.

The original proposal considered moving the database into a SharedWorker.
Our driver calls [createSyncAccessHandle()](https://developer.mozilla.org/en-US/docs/Web/API/FileSystemFileHandle/createSyncAccessHandle),
which requires a dedicated worker. Moving the existing worker code into a
SharedWorker would still leave us with a storage problem.

## Two ways to use IndexedDB

| Question | SQLite backed by IndexedDB | Dexie over IndexedDB |
| --- | --- | --- |
| What gets stored? | SQLite database pages | Records and indexes defined by Helm |
| How do we build the map? | Keep the primary-star and node join | Match primary stars to nodes by ID in memory |
| How do we find routes? | Keep the indexed edge queries | Index each endpoint by pilot and build an adjacency map |
| How do other tabs learn about writes? | Notify them after commit and reread affected data | Observe committed changes with Dexie live queries |
| Main uncertainty | Lock contention and asynchronous SQLite performance | Cost of replacing queries and preserving rollback behavior |

### Keep SQL and change the storage driver

The installed `wa-sqlite` package includes `IDBBatchAtomicVFS`. Give each
tab its own worker and connection to the same database. Use the asynchronous
SQLite build and let the driver coordinate access during transactions.
Remove the tab-lifetime disk lease for this experiment.

This preserves the existing repositories, joins, indexes and savepoints.
[wa-sqlite describes its storage drivers as examples](https://github.com/rhashimoto/wa-sqlite).
Test simultaneous opens, reads during an import, contention between
writers and recovery after a worker closes mid-write. Measure how long
Settings waits while another tab is syncing.

### Use Dexie directly

Keep the [Datacore API](../../resources/packages/datacore/src/types.ts)
between navigation and storage. Start with three representative operations
before rewriting every repository.

1. Import a verified catalog and build the same primary-star map. Compare
   saving the compact snapshot and building JavaScript maps on open with
   storing individual records indexed by node ID. Include companion stars
   in system details.
2. Load the pilot's edges and waypoint endpoints. Reuse the TypeScript
   [shortest-path algorithm](../../resources/packages/datacore/src/user-edges.ts)
   and verify the same distances, edge order and next hop.
3. Observe catalog and route metadata with [liveQuery](https://dexie.org/docs/liveQuery%28%29).
   Feed changes into the existing WordPress navigation store. Settings
   should need only counts, timestamps and catalog identity.

There is one concrete contract mismatch. Our [transaction tests](../../tests-e2e/datacore.spec.ts)
let a caller catch a failed inner write and commit the outer transaction.
[Dexie nested transactions](https://dexie.org/docs/Dexie/Dexie.transaction%28%29)
abort the parent too. Check whether production callers need partial
rollback. Document any proposed change to that guarantee before adopting
Dexie. A failed catalog import must always leave the last usable map intact.

[JsStore](https://jsstore.net/docs/select/join/) is another option if
expressing joins becomes the main obstacle. Its SQL-like queries would
still require translating the existing SQL.

## Requirements for shared storage

- Keep WordPress authoritative. Preserve the [catalog format and REST fallback](../dev/star-catalog.md).
  Store shared systems and stars by Origin. Scope route data and freshness
  metadata by Origin and pilot. Switching players must never reveal another
  pilot's connections.
- Coordinate downloads separately from database writes. When two tabs
  start cold, acquire a short-lived [Web Lock](https://developer.mozilla.org/en-US/docs/Web/API/Web_Locks_API)
  for the refresh and recheck freshness after acquiring it. The waiting
  tab can then reuse a successful import. Keep network requests outside
  the write transaction.
- Commit the verified snapshot and its metadata together. Preserve
  waypoints required by known routes. Refreshing the catalog must never
  grant a route or overwrite a newer discovery.
- Refresh affected WordPress selectors after a commit. For SQLite, use
  [BroadcastChannel](https://developer.mozilla.org/en-US/docs/Web/API/Broadcast_Channel_API)
  to signal a change without sending private rows. A resumed tab should
  recheck persisted metadata in case it missed a notification.
- Keep manual sync explicit. Opening Settings should issue zero map
  requests, even when another tab is importing a catalog.

## How to verify the decision

Run the current OPFS implementation and the Dexie candidate against the same
seeded Origin and browser profiles. The [existing measurements](../dev/star-catalog.md#integrated-browser-measurements)
cover 3,873 systems and 4,060 stars. Repeat the tests with a larger
catalog and a pilot with a multi-leg route.

| Scenario | Record |
| --- | --- |
| Cold and warm Bridge visits | Time to select a star, bytes transferred, worker startup and import time |
| Two simultaneous cold visits | Catalog downloads, route requests, lock waits and time until both maps respond |
| Bridge and Settings open together | Time until counts agree after manual sync and after a discovery |
| Failed import or closed writer | Last readable digest, route integrity and whether the surviving tab needs a reload |
| Player or Origin change | Visible edges, waypoint access and stale responses from the previous session |

Dexie removes the need for a browser SQL runtime and provides change
notifications across tabs. The cost is reimplementing the joins, indexed
lookups and rollback behavior. Record the results in the
[verification task](../../.plans/tasks/datacore-08-verify-indexeddb-parity-and-recovery.md).
Revisit the SQLite driver only if the replacement cannot meet the contract.
