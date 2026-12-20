# Ship Actions

A ship action records a command performed by a ship, such as a jump or route scan.
It persists the command, execution state, public results, and lifecycle in
`helm_ship_actions`, represented by `Helm\ShipLink\Models\Action`.

## Structure

| Field                        | Purpose                                                                                                         |
| ---------------------------- | --------------------------------------------------------------------------------------------------------------- |
| `id`, `ship_post_id`, `type` | Identify the action, its ship, and the operation.                                                               |
| `params`                     | Accepted command and context, populated during initialization and unchanged during execution.                   |
| `runtime_state`              | Private execution bookkeeping and history retained after termination.                                           |
| `result`                     | Accumulated public state produced during execution, exposed through the API while running and after completion. |
| `status`                     | Lifecycle state: `pending`, `running`, `fulfilled`, `partial`, or `failed`.                                     |
| `deferred_until`             | Due time for the next processing checkpoint, not necessarily the whole action's completion time.                |
| `processing_at`              | Timestamp of the active worker claim.                                                                           |
| `retry_at`, `attempts`       | Earliest technical retry and consecutive failures at this checkpoint.                                           |
| `created_at`, `updated_at`   | Game timestamps for the Timeline.                                                                               |
| `recorded_at`                | Real UTC when a terminal result was recorded, used for pruning.                                                 |

## Queue timing

Compare `deferred_until` with the Origin game clock. Worker leases (`processing_at`)
and technical backoff (`retry_at`) always use real UTC. A speed change never
rewrites a queued deadline. A five-minute cycle at 60× becomes eligible after five
real seconds, subject to the normal worker poll, claim and retry rules.

Use game time for power and shield recovery, private finds and visits. A late worker
records the logical checkpoint for each find or jump leg. WordPress publication
still waits at least one real hour after processing the departure. Ship state and
inventory audit timestamps stay on real UTC.

## Usage

Validation and initialization establish `params`, including server-captured context
such as the origin. Do not modify params mid-flight. Changing execution cursors,
timing anchors and private calculations belong in `runtime_state`.

The [ship worker](../getting-started.md#background-jobs) claims up to 50 actions at
a time. One poll handles up to four sets. Unreadable rows count toward the claim
limit. Ordering is local to a set of claims. Each claim set runs checkpoints in
deadline order with action ID as the tie-breaker. Each checkpoint commits
separately. The worker locks the action and verifies its claim before locking the
ship and checking its action slot. A successful checkpoint clears its technical
retries. The next checkpoint still follows the original game clock. If mining was
due at noon and the worker retries at 12:01, the noon cycle still resolves at noon.
The 12:01 cycle can then run in the same pass. A technical retry never changes power
charges, scan odds or travel timing by shifting the original checkpoint.

At the retry limit, an open action with a `retry_at` time is eligible only for
[failure cleanup](database-locking.md). An unreadable row has the same attempt limit
and a null `retry_at`. Only these blocked rows can be resumed after repair.

Resolvers perform work at scheduled checkpoints, update execution state, and collect
public facts in `result`. Results are not restricted to terminal states: completed
legs or discoveries can be published while an action continues. Keep private
mechanics out of results. Runtime state is excluded from public action resources;
deliberately represent any information the API needs in `result` instead of exposing
the internal object wholesale.

If work remains, keep the action non-final and schedule its next checkpoint.
`fulfilled`, `partial`, and `failed` are terminal; `partial` means execution has
stopped with a partial outcome, not that an active action has made progress.
Consumers use `status` to determine finality, not the presence of a result. Retain
runtime state after termination for debugging. Completed or failed actions must not
resume because that state still exists. Scan history includes discoveries, misses,
and continuation rolls; its `depth` counts discovered hops.

Persistent ship facts, such as position and remaining core life, belong in ship
state or components. Action data records the command, its execution, and the public
facts it produced. Each action type defines its own params, runtime, and result
shapes within this contract.

Jump and route scan use action-specific `Params` and `Result` objects with
`fromArray()` / `toArray()` storage boundaries. Scan also has a `RuntimeState`
object; jump does not currently use private runtime state. Nested discovery, leg,
and cycle records use PHPStan array shapes. Validators check raw command input; DTOs
describe the data used during execution.

## CLI inspection

Use `wp helm action get <id>` to inspect a complete stored record without processing
the action. `DiagnosticActionResource` includes raw `params`, `result`, and
`runtime_state`, worker lock and retry fields, and timestamps. It does not calculate
public progress or include diagnostic logs. Player REST and MCP reads continue to
use `ActionResource`, which excludes private state.

```bash
lando wp helm action get 39 --format=json
lando wp helm action get 39 --field=status
lando wp helm action get 39 --field=runtime_state --format=json
lando wp helm action get 39 --fields=id,status,result --format=json
```

The default format is a field/value table; JSON, CSV, and YAML are also supported.
JSON preserves nested data. Invalid IDs, missing actions, and unknown fields produce
an error with a nonzero exit status.
