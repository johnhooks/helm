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
