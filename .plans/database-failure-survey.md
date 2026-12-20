# Database failure survey

[DB-01](tasks/db-01-survey-database-failure-handling.md) covers the
player abilities branch at `93bf503` with the local
[DB-02](tasks/db-02-reject-unverified-power-mode-changes.md) fix.
The table records the original failures. DB-03 through DB-08 are
complete. The task records describe the fixes and verification. The
remaining review leads below have not been reproduced.

## Reproduced in isolated WordPress tests

Run a disposable Slic site with two pilots, default fittings and a route
scan away from Sol. Use a WordPress `query` filter to replace just the
target statement with a SELECT against a nonexistent column. Suppress
database output only for the probe, remove the filter and restore error
reporting in a finally block. Compare healthy results, injected failures
and subsequent reads. Advance only the fixture clock.

| Priority | Operation                                                                                                                                        | Observed result                                                                                                                                                                                                                                                                                                                           | Smallest fix                                                                                                                                                |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| P1       | [Ship state](../src/Helm/ShipLink/WpdbShipStateRepository.php), `find()` and `findOrCreate()`                                                    | GET returned 200 with node 1 and no action for a ship at node 2 with an active scan. At the deadline the worker reported one processed, zero retries. The action failed with `helm.ship.no_position`. The persisted node remained 2 but the action slot was cleared. A healthy control spent 1 MJ, completed one cycle and kept scanning. | [DB-03](tasks/db-03-stop-on-unreadable-ship-state.md) Throw before initializing defaults and check the insert.                                              |
| P1       | [Loadout](../src/Helm/ShipLink/WpdbLoadoutFactory.php) and [fitted inventory](../src/Helm/Inventory/WpdbInventoryRepository.php), separate JOINs | Factory footprint fell from 100 to zero. The systems REST endpoint returned 200 with zero of five fitted components. This does not establish the original cause of [UI-08](tasks/ui-08-investigate-ship-systems-loadout-assert.md).                                                                                                       | [DB-04](tasks/db-04-reject-failed-loadout-queries.md) Check both reads before building the result.                                                          |
| P1       | `DriveWatch::record()` (retired)                                                                                                                 | With zero rolls a healthy sample produced one observation and replay added none. A failed receiver read or observation insert sealed the leg with zero observations even after replay. A failed seal silently skipped sampling and a second call could still record it.                                                                   | [DB-05](tasks/db-05-preserve-drive-observations-on-failure.md) Retire the jump-triggered prototype. Move listening to a future receiver cycle.              |
| P2       | [Nodes](../src/Helm/Navigation/WpdbNodeRepository.php) and [edges](../src/Helm/Navigation/WpdbEdgeRepository.php)                                | A valid unreachable target became `helm.navigation.invalid_target` through `helm/plan-route`. A known edge became null. A failed insert led to a return type error in `save()`.                                                                                                                                                           | [DB-06](tasks/db-06-distinguish-navigation-database-failures.md) Guard global graph reads and writes before interpreting absence or consuming an insert ID. |
| P2       | [Action pages](../src/Helm/ShipLink/WpdbActionRepository.php), `findForShipPaginated()`                                                          | With one active action, `helm/list-actions` returned the same empty page and null cursor as before the first order. Timeline and ship log reconstruction share this query.                                                                                                                                                                | [DB-07](tasks/db-07-reject-unreadable-action-history-pages.md) Reject the failed page before calculating pagination.                                        |
| P2       | [Event replay](../src/Helm/Broadcasting/WpdbEventRepository.php), replay and latest cursor queries                                               | An authorized channel with two events returned no events, cursor zero and no error through `EventStream`. The initial cursor also became zero. Permanent event loss was not demonstrated.                                                                                                                                                 | [DB-08](tasks/db-08-report-event-stream-read-failures.md) Surface the read failure and retain the last good cursor.                                         |

## Scope and checks

The inventory counted 178 direct `$wpdb` calls in 24 plugin files and
two maintenance scripts. These include 115 reads, 38 insert, update
and delete calls and 25 raw queries. Counts describe the review surface.
The probes above covered selected paths.

-   **Transactions and workers.** [Transaction](../src/Helm/Database/Transaction.php)
    checks transaction commands. The savepoint probe accounts for database
    differences. [ActionProcessor](../src/Helm/ShipLink/ActionProcessor.php)
    retries thrown technical failures. Returning a plausible model instead
    bypasses that protection. Claim selection, locked action reads and
    retained scan work check database failures.
-   **Discovery, inventory and ownership.** The system discovery repository
    checks reads and writes. Private node and edge repositories check
    reads before using or caching results. Cargo and wreck reads check
    errors before interpreting empty inventory. Refit and salvage check
    transfer results. The catalog snapshot and star search check read errors.
    Keep the distinction between no matching rows and a failed query,
    including a valid zero-row update.
-   **Public responses.** Bridge and player abilities share ship and
    action access checks. MCP delegates to registered abilities. The
    DB-02 regression tests exercise REST and ability permissions.
    The survey did not inject faults over the MCP transport.
-   **Ship logs and maintenance.** Comment delivery checks errors on its
    first-visit, removal and comment ID reads. The arrival lock stops
    on a missing result. Both `bin/initialize-sensor-scan-rates.php` and
    `bin/reset-route-scans.php` check database failures.
-   **Browser storage.** [IndexedDB](../resources/packages/datacore/src/db.ts)
    rejects failed requests and aborts a transaction on callback failure.
    The [client](../resources/packages/datacore/src/client.ts) and
    [navigation sync](../resources/packages/nav/src/sync.ts) propagate failures
    through Helm errors. Vitest covered failed access and bulk rollback.
    Browser quota exhaustion and crashes after commit were not simulated.

## Remaining review leads

These are code observations without fault-injection evidence. Confirm
impact before adding recovery mechanisms.

-   **P2.** `WpdbProductRepository::findByIds()` can return just the
    warm cache hits when the query for uncached products fails.
    `find()` and `WpdbInventoryRepository::find()` also conflate failure
    and absence. Check the query before returning partial catalogs or
    missing components. Check ID and operation context on cargo errors.
-   **P2.** `PublicMap::shipCountsBySystem()`,
    `StarRepository::findBySystemId()` and
    `CelestialRepository::findByNodeIds()` could hide ships or bodies on
    a failed read. Guard these projections before caching or publishing.
    Trace remaining callers of the older `DiscoveryRepository` and
    `RouteRepository` before changing their unchecked reads and writes.
-   **P3.** `DbCommand::status()` and `Schema::tablesExist()` can
    interpret a failed table probe as absence. `ExportCommand::loadEdgesForNodes()`
    can produce an incomplete export. Other action lists and counts can
    underreport work. Stop with an operator error before reporting
    success. Preserve the operation and underlying cause on failed
    transaction commands without exposing SQL to players.

This was a review of Helm persistence and its callers. It did not audit
WordPress core, every metadata operation, cache backend outages or every
possible connection failure. [DEV-04](tasks/dev-04-inject-wordpress-database-connection.md)
tracks connection injection separately.
