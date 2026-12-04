---
status: draft
area: navigation
priority: p2
---

# Share the persistent datacore cache across tabs

## Problem

Each Helm tab currently starts a dedicated SQLite worker. The AccessHandlePoolVFS
storage driver holds exclusive OPFS file handles, so a second worker cannot open
the same persistent cache. This previously crashed bridge startup with an access
handle error that the error boundary presented as a lost ship link.

The local fix uses a Web Lock to give one worker ownership of the persistent
cache. Additional tabs use independent memory caches populated from the server.
Startup also handles files held by older builds and terminates failed workers.
This supports multiple tabs, but additional tabs repeat cache hydration and lose
their cached data when closed. Their caches can also be refreshed independently.

## Proposed solution

Evaluate a SharedWorker as the owner of the persistent datacore connection, with
individual tabs connecting through MessagePorts. Keep the existing datacore
repository API so navigation consumers do not need to know which worker transport
serves their queries. Confirm browser support and build compatibility before
committing to this implementation.

Provide one persistent cache owner for compatible tabs on the same site. Serialize
requests through that owner, including complete transaction callbacks or an
explicit transaction ownership protocol. Sharing a SQLite connection must not
allow another tab's writes to enter an in-progress savepoint transaction.

Coordinate cache synchronization and notify connected tabs when cached navigation
data changes. Sharing storage alone does not update each tab's WordPress data
store. Avoid duplicating a full catalog download when another tab is already
performing the same synchronization. Preserve existing per-player discovery
scoping and authenticated fetch permissions. A connection must retain its user
identity, and logout or account changes must not expose another player's records.

Define worker identity and lifecycle across navigation, refresh, suspended tabs,
closed ports, worker crashes and application upgrades. Different builds must not
silently exchange incompatible messages or open competing persistent workers.
Recover from a terminated worker by reconnecting and rehydrating from authoritative
server data without leaving callers waiting indefinitely.

Retain the current persistent-owner and memory-cache approach where SharedWorker
is unavailable or incompatible. Temporary caching is acceptable when necessary;
opening an additional tab must remain a supported operation.

Keep WebSocket connections and ship action broadcasting outside this task. Sharing
the datacore does not require centralizing live transport, scheduling game work in
the browser or changing the backend's authority over game state.

## Validation

- Open two tabs and verify that both render and use the shared persistent cache.
- Refresh or close the first tab while the second continues querying and syncing.
- Verify that simultaneous startup performs one catalog synchronization and that
  connected tabs refresh their navigation stores after relevant cache changes.
- Exercise simultaneous reads, writes and transactions from separate ports without
  interleaving transaction ownership or losing responses.
- Test worker termination, disconnected ports, suspended tabs and mixed build
  versions with bounded errors and successful reconnection.
- Confirm per-player discovery isolation during logout and account changes.
- Confirm that browsers without SharedWorker retain working multiple-tab behavior.

## Relevant code

- `resources/packages/datacore/src/client.ts`
- `resources/packages/datacore/src/worker.ts`
- `resources/packages/datacore/src/storage.ts`
- `resources/packages/nav/src/store/actions.ts`
- `resources/packages/nav/src/sync.ts`
