# Share Datacore across tabs with native IndexedDB

Open the Bridge in one tab and Settings in another. Settings should show the same
saved catalog and the current pilot's route count without downloading the map. If
the pilot discovers a connection in the Bridge, Settings should update. Closing
either tab should leave the other usable.

## Decision

Use
[IndexedDB](https://developer.mozilla.org/en-US/docs/Web/API/IndexedDB_API/Using_IndexedDB)
directly inside `@helm/datacore`. The existing
[Datacore API](../../resources/packages/datacore/src/types.ts) already describes the
queries Helm needs. Keep the WordPress navigation store,
[compact catalog and REST fallback](../dev/star-catalog.md) and server authority
intact. The
[milestone results](../../.plans/datacore-indexeddb.md#verification-results) cover
the switch and verification.

## Why the second tab loses the map

At `07aecb7`, each tab starts a dedicated SQLite worker. The first worker holds
exclusive handles to the origin-private file system (OPFS). The others use
independent in-memory databases. A second Bridge downloads its own copy, and
Settings sees no saved map in its temporary database.

A SharedWorker cannot run our existing driver because
[createSyncAccessHandle()](https://developer.mozilla.org/en-US/docs/Web/API/FileSystemFileHandle/createSyncAccessHandle)
requires a dedicated worker. Backing SQLite with IndexedDB would preserve SQL joins
and savepoints but retain the worker, WASM and page storage driver. The queries fit
native keys and indexes, and the navigation store can already refresh specific
views. A runtime wrapper adds little here.

## What Datacore owns

Keep shared code limited to opening and upgrading the database, turning requests
into typed results and waiting for transactions to complete. Keep query logic in the
repositories. Each tab opens its own connection to one database per WordPress site
and Origin. Use the same database when the compact manifest is unavailable.

| Data     | Storage and access                                                                                                                                               |
| -------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Nodes    | Key by ID and index by type. Replace systems without deleting waypoints.                                                                                         |
| Stars    | Key by ID and index by node. Match primary stars to system positions in memory and retain individual companion coordinates for details.                          |
| Routes   | Key by pilot and edge ID. Index both endpoints by pilot for undirected lookups and reuse the [path search](../../resources/packages/datacore/src/user-edges.ts). |
| Metadata | Keep catalog identity and counts shared. Scope route freshness and revisions to the pilot.                                                                       |

The first upgraded Bridge rebuilds its cache from WordPress. Leave OPFS and
unrelated browser data untouched. Opening Settings alone must never start hydration.

## Transaction ownership

The three [sync paths](../../resources/packages/nav/src/sync.ts) prepare their data
before starting a write. Each callback receives repositories bound to a single
native IndexedDB transaction.

```ts
await datacore.transaction(async (tx) => {
	await tx.clearStars();
	await tx.insertStars(stars);
	await tx.setMeta(META_STAR_COUNT, String(stars.length));
});
```

Use `tx` for every read and write inside the callback. Pass it to helpers. Methods
on the outer Datacore instance open independent transactions. Keep downloads, timers
and Web Lock acquisition outside the callback. The browser can commit once there are
no pending database requests.

No production caller needed SQLite savepoints. The callback exposes no nested
transaction API. A failed request aborts the whole write, even if its rejection is
caught. A thrown callback error also aborts the active transaction. Notify observers
only after a successful commit.

## How two tabs refresh

1. Acquire a
   [Web Lock](https://developer.mozilla.org/en-US/docs/Web/API/Web_Locks_API) for
   the refresh. Recheck persisted freshness once the lock is held. A waiting tab can
   use the first successful import.
2. Fetch and validate the data before opening a write transaction. Check the current
   pilot and Origin before applying results. Hold the refresh lock through commit so
   a discovery cannot race a catalog download. Commit related records and metadata
   together. An interrupted import must leave the last good snapshot readable.
3. After commit, update the writing tab and signal a change on the database's
   channel over
   [BroadcastChannel](https://developer.mozilla.org/en-US/docs/Web/API/Broadcast_Channel_API).
   Keep private route records out of messages. Each tab reads the data it needs and
   invalidates affected paths, adjacency and counts.
4. Recheck saved revisions on resume in case a tab missed a notification. Close
   stale connections on a schema change so other tabs can upgrade.

## How to verify the decision

Use the same pilot in two Bridges and Settings in one browser profile. Give only one
Bridge the server event. This isolates local propagation from WebSocket and
Heartbeat delivery. Tabs may update at different moments, but the rendered views
must converge without a reload.

| Scenario                                              | Expected outcome                                                                    |
| ----------------------------------------------------- | ----------------------------------------------------------------------------------- |
| One Bridge discovers a route                          | Both maps show it, a cached route preview updates and Settings shows the new count. |
| Settings syncs a replacement catalog of the same size | Both maps reflect the new data and retain independent camera positions.             |
| A tab misses a notification                           | On focus or resume it compares saved revisions and reloads affected data.           |
| A writer fails during import                          | Every tab retains the last committed snapshot.                                      |
| The first Bridge closes                               | Another Bridge can still read and update the same cache.                            |
| Persistent storage is denied                          | The tab reports a recoverable error without creating a private copy.                |
| The pilot changes                                     | The new pilot sees only their own routes, even if an earlier read completes late.   |

Record results in the
[verification task](../../.plans/tasks/datacore-08-verify-indexeddb-parity-and-recovery.md).
