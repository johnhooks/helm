# Ship action diagnostics

Helm projects top-level `ShipLink` and `Action` objects passed in PSR log context
before interpolation and buffering. Use the keys `ship` and `action` to supply
`ship_id` and `action_id`. Other top-level keys retain just the ID. Never pass an
object graph, credentials or a raw command payload as diagnostic context.

## WordPress configuration

Define logging constants in `wp-config.php` before loading `wp-settings.php`. Each
constant takes precedence over its matching process environment variable. A site can
explicitly disable private snapshots even if the host enables them.

```php
define('HELM_LOG_DIR', '/private/helm-logs');
define('HELM_LOG_LEVEL', 'warning');
define('HELM_LOG_BUFFER_SIZE', 200);
define('HELM_LOG_DIAGNOSTICS', false);
```

Use a writable directory outside the web root. Unknown levels use `warning`. For a
diagnostic run, change the level to `debug`, set `HELM_LOG_DIAGNOSTICS` to `true`
and add `define('HELM_LOG_RUN_ID', 'flight-example');`. Keep web and worker
configuration in sync.

Private, allowlisted snapshots default to off. Include a game instant as
`checkpoint_at` to evaluate power and shields. Projection reads the existing models
and recovery anchors. A mismatched ID or failed projection omits the snapshot and
marks the record.

The existing [logging settings](route-scan-work.md) still control output.
`HELM_LOG_LEVEL=debug` writes immediately. The default warning trigger can discard a
whole quiet request. See the [design](../ideas/ship-action-diagnostics.md).

## Following a checkpoint

Start with the ship and action IDs on `action.started`. Each `action.checkpoint` has
its own attempt ID, the original game deadline and an already-loaded clock sample.
Compare `game_lag_seconds` with real `execution_ms`. A worker catching up can emit
several intervals for one action in one pass.

Count only `committed` changes. A superseded claim is `skipped`. A failing
calculation that unwound its transaction is `rolled_back`. A savepoint cannot prove
that its parent committed, so it reports `unknown`, as does an uncertain commit.
Check `action.retry_scheduled` for the real retry deadline and saved flag.
`action.failed`, `action.stopped` and `worker.batch` describe terminal failures,
player cancellation and nonempty queue passes.

## Reading decisions

-   For a system scan, read `interval` for the rates actually used, including a
    shortened final interval. The action runtime after the checkpoint holds the next
    quote. Compare `resources` and `salvage` independently. Each records prior work,
    gain, threshold tested, next threshold and the source of a find. `survey`
    instead reports structural coverage.
-   For a route, compare `route.work_tested` and `after.action.runtime.work` to see
    resets and retunes. Match existing scan events by `attempt_id`. Probability is
    recorded without the random draw.
-   For a jump, compare the initial charge on `action.started` with the ship's power
    after reserving the first leg. Each `leg` records arrival, wear and any
    reservation for the following leg.
-   For mining and salvage, distinguish `batch` from `next_batch`. A full hold can
    prevent the next cycle after the current one delivered cargo. Use
    `mining.awarded` or `salvage.awarded` on committed checkpoints only.
-   Follow equipment IDs across `ship.refitted` and charge across
    `ship.power_mode_changed`. No record copies the full hold or action history.

## Correlating a playtest

Choose a new private run ID for each fresh world. The first character must be an
ASCII letter or digit. The rest can also include dots, underscores and hyphens. IDs
longer than 64 characters or invalid IDs are ignored. Set these environment
variables for **both** WordPress and the queue worker, then restart them.

```sh
export HELM_LOG_DIAGNOSTICS=true HELM_LOG_LEVEL=debug
export HELM_LOG_RUN_ID=flight-example
export HELM_LOG_DIR=/private/helm-logs
```

Keep the directory outside the document root. Use a restricted location and
disposable test accounts. Never put a password, player name or connection string in
the ID. Verify the same run on a web order and a worker checkpoint before running a
long session. Keep a separate private decision log with round, pilot, game time,
ship ID and action ID. Record the end of the last turn before checking later
results. A wait or a retry is not a new order.

```sh
jq -c --arg run "$HELM_LOG_RUN_ID" '
  .context | select(.run_id == $run)
  | select(.event == "action.started" or .event == "action.checkpoint")
  | {event,ship_id,action_id,checkpoint_at,outcome}
' "$HELM_LOG_DIR"/helm-*.log

jq -r --arg run "$HELM_LOG_RUN_ID" --argjson action 1 '
  .context | select(.run_id == $run and .action_id == $action)
  | select(.event == "action.checkpoint" and .outcome == "committed")
  | [.checkpoint_at,.clock.speed,.game_lag_seconds,.interval.spent_mj,
     .salvage.work_after,.salvage.threshold,.salvage.crossed] | @tsv
' "$HELM_LOG_DIR"/helm-*.log
```

Restore the original settings when finished. Restart any processes that inherited
the diagnostic environment. Keep raw evidence local. Publish aggregate counts and
timings only.

## Local verification

A fresh two-pilot run at 600× produced six decisions and two accepted orders. Both
web submissions joined to their worker records. The survey reached ten known bodies
in 30 intervals. The route scan was unfinished at the final decision and succeeded
on interval 71 during reconciliation. An invalid scan focus produced no new order.
Both ships finished idle with unchanged equipment and empty holds.

The eight nonempty worker passes were roughly 5.26 real seconds apart, with 3–21
checkpoints per pass. All 101 attempt IDs were distinct and deadlines joined without
gaps. The checkpoint lines used 353,825 bytes in total, with a median of 3,429
bytes. These figures exclude other log events. The session exercised route scanning
and structural survey, not a full equipment or salvage campaign.

## Cost and isolation

The [checkpoint regression test](../../tests/Wpunit/Logging/CheckpointTest.php)
replays two due intervals inside savepoints at 1× and 600×. The first discovers a
deposit and the second earns work without a find. The test compares persisted ship
state, next deadline, action result, runtime, discovery records, search progress and
query counts with diagnostics disabled, enabled and throwing on every write. A
separate failed event write rolls back the attempt before retry.

A local timing probe repeated this scenario 50 times per speed and mode after
warming caches. Two resolver calls issued 44 queries in every run. Median elapsed
time for the pair was 2.76 ms disabled and 3.21 ms with an in-memory test handler
and a local JSON file. This measures the two calls together, including output. The
`execution_ms` on an individual attempt ends before emission. These timings are a
local sample, not a performance guarantee. Filesystem latency, rotation and
concurrent workers can change the cost.

Both the normal and detailed WordPress suites passed on the same gameplay code. The
detached simulator kept its disabled logger. No new data is stored on ships, actions
or discovery records.
