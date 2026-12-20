# Ship action diagnostics

Helm projects top-level `ShipLink` and `Action` objects passed in PSR log context
before interpolation and buffering. Use the keys `ship` and `action` to supply
`ship_id` and `action_id`. Other top-level keys retain just the ID. Never pass an
object graph, credentials or a raw command payload as diagnostic context.

Set `HELM_LOG_DIAGNOSTICS=true` for private, allowlisted snapshots. It defaults to
off. Include a game instant as `checkpoint_at` to evaluate power and shields.
Projection reads the existing models and recovery anchors. A mismatched ID or failed
projection omits the snapshot and marks the record.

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
