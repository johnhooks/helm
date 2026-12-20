# Follow a ship through game time

**Idea for local playtests.** Capture what changed on each ship at every action
checkpoint, including cycles where the pilot found nothing. Write structured JSON
through the existing Helm logger. Keep the action record small enough to run the
game and explain the outcome to the pilot.

The useful unit of observation is one decision the game engine made. Given a ship,
an action and a point in game time, we should be able to explain what the engine
knew, what it calculated, what it charged and what survived the transaction.

Start with [the questions from five pilots](#questions-from-five-pilots), see
[one checkpoint in JSON](#example-of-one-checkpoint), or jump to the
[proposed experiment](#first-experiment).

## Questions from five pilots

A local [playtest](autopilot-playtesting.md) ran five pilots for 250 rounds at 600×.
Their 1,250 decisions included 889 waits. The server accepted 289 new actions.
Between two decisions, a ship could complete many cycles or sit idle for hours. A
transcript of the pilot's turns misses most of the game.

-   **Sable found no wrecks in the first 133 hours of searching.** Was the sensor
    wrong, did the scan stop advancing, or did the pilot move too soon? Those hours
    were spread across 16 systems. None of the first 15 visits accumulated 13 hours.
    The last scan continued after the pilots stopped taking turns. It found an ACU
    Mk I in a wreck at 18 hours in that system, then ran out of power. We want to
    plot each system's saved search work and the threshold it had to cross.
-   **Meridian stopped mining with 199.6 of 200 m³ occupied.** The order allowed ten
    units per cycle. Eight remained in the deposit, requiring 0.8 m³. Only 0.4 m³
    was free. The next 74 decisions were waits. We want to see the capacity decision
    and whether the ship paid for the rejected batch. The pilot's reason for waiting
    belongs in the separate turn log.
-   **Zenith reached HYG_119242, 20.41 light-years from Sol.** From the first order
    to arrival took 15 days, 13 hours, 28 minutes and 56 seconds of game time, about
    37 real minutes at 600×. The 22 jumps occupied 1 day, 17 hours, 49 minutes and
    49 seconds. Where did the rest go? Separate productive scans, failed attempts,
    deliberate stops, idle gaps, and worker delays. Distance from Sol and distance
    actually flown answer different questions.
-   **Kestrel charted 39 connections.** Which scans added a new way out? How often
    did a promising sweep end in a waypoint, a retune, a power failure or a usable
    route? Can we explain a falling chance without treating every drop as lost work?
-   **Caldera changed power mode and recovered a spare sensor.** Did the next
    interval use the new rates? Could we tell the difference between acquiring a
    part and fitting it? The starter sensor stayed installed.

These observations came from pilot decisions, action histories and follow-up reads.
The detailed events below are proposed. A future run should let us answer these
questions without repeatedly polling each ship or guessing what happened between
reads.

## Where the information belongs

| Record                                                | Purpose                                                         | Lifetime                     |
| ----------------------------------------------------- | --------------------------------------------------------------- | ---------------------------- |
| Ship, inventory, discoveries and action rows          | Play the game, resume work, protect ownership and show outcomes | Governed by gameplay         |
| [Timeline and action results](../dev/ship-actions.md) | Explain orders and outcomes to the owning pilot                 | Player history               |
| [Public ship log](../dev/ship-logs.md)                | Publish selected visits and stories                             | Public history               |
| Pilot turn log                                        | Explain what the pilot saw, tried and reported                  | Private playtest artifact    |
| Server diagnostics                                    | Explain calculations, transaction outcomes and timing           | Private, disposable, rotated |

No new table, action columns, serialized cycle history or REST fields. Do not append
traces to `result`, `params` or `runtime_state`. The game must behave identically if
every diagnostic record is discarded. The logs can support a playback of observed
state. They cannot restore the world or prove that an unobserved event never
happened.

## Two independent logging decisions

[Helm's logging provider](../../src/Helm/Logging/Provider.php) already uses Monolog,
PSR message interpolation, a JSON formatter and a `FingersCrossedHandler`. With a
log directory it rotates daily and keeps seven files. Otherwise it can write to
stderr. The default trigger is `warning` and the buffer holds 200 records. A quiet
worker invocation can finish without writing any of its successful checkpoints.

Keep the existing trigger and add a separate switch for detail. A playtest that
needs a continuous record would set both on the web process and the worker.

```dotenv
HELM_LOG_LEVEL=debug
HELM_LOG_DIAGNOSTICS=true
```

| Trigger   | Diagnostics      | What to expect                                                      |
| --------- | ---------------- | ------------------------------------------------------------------- |
| `warning` | Off, the default | Existing failure context with compact ship and action references    |
| `debug`   | Off              | Immediate ordinary events, useful for checking lifecycle order      |
| `warning` | On               | Detailed context around warnings, subject to buffering and eviction |
| `debug`   | On               | Every instrumented checkpoint, including quiet successes            |

An enabled processor cannot recover an event the application never emitted. Add
explicit checkpoint events for all action types. Keep expensive capture and new
high-volume events behind the diagnostics switch. Keep current errors, warnings and
useful lifecycle events available in normal operation.

At the start of a session, record the effective settings, worker poll interval,
clock sample, build revision, and a run identifier shared by the web process, worker
and pilot runner. Use a fresh run identifier after reseeding. IDs can recur when
local worlds are rebuilt. Verify a harmless event reaches the expected file from
each process before trusting the run. A debug setting in the standalone development
site says nothing about the worker serving another Origin.

## Pass the objects already in hand

Use Monolog processors at the logger level. They receive the record before
buffering. A formatter that first touches a live object when the buffer flushes
could describe the ship several cycles later.

```php
$logger->debug('Resolved action {action_id} for ship {ship_id}', [
    'event' => 'action.checkpoint',
    'ship' => $ship,
    'action' => $action,
    'checkpoint_at' => $dueAt,
]);
```

This illustrates the calling convention. A full checkpoint also carries the frozen
inputs, timing and calculation described below.

-   **ShipProcessor** recognizes the
    [ShipLink contract](../../src/Helm/ShipLink/Contracts/ShipLink.php). It can
    describe a ship already built for the operation. It must never call
    `ShipFactory` or fetch a ship on the strength of an ID.
-   **ActionProcessor** in the logging namespace recognizes the
    [action model](../../src/Helm/ShipLink/Models/Action.php). Keep it distinct from
    the [queue processor](../../src/Helm/ShipLink/ActionProcessor.php). It reduces
    parameters, results and private runtime state to named scalar fields.
-   Run these before `PsrLogMessageProcessor`. Preserve existing `ship_id` and
    `action_id` filters and placeholders. For the canonical `ship` and `action`
    keys, supply missing IDs from the objects and remove the objects. An action
    alone can identify its ship. A record with only IDs remains valid.
-   Use `LogRecord::with()` to return the normalized context. Never mutate the
    models. If the caller already supplied IDs, check for mismatches in tests. Never
    silently associate a snapshot with the wrong ID.
-   Keep the first version to explicitly supported context fields. A collection of
    ships or a nested before/after structure should contain projected values. Avoid
    walking arbitrary objects or following relationships.

The normal context for the example could be as small as this.

```json
{
	"event": "action.checkpoint",
	"ship_id": 4068,
	"action_id": 287,
	"checkpoint_at": "2027-01-05T23:28:54Z"
}
```

The IDs are the ordinary representation of the two objects. Existing event fields
such as a status or a stop reason stay useful. In diagnostic mode the processors add
bounded detail alongside those same IDs. Keep the public ship resource and its links
out of this path.

### Who knows which values?

A processor can describe the state it receives. It cannot infer which branch of a
calculation ran or recover a value the resolver has already overwritten.

| Owner                        | Capture here                                                                                   |
| ---------------------------- | ---------------------------------------------------------------------------------------------- |
| Queue worker                 | Poll and batch identity, claim time, attempt, lease, backlog observed, retry decision          |
| Action lifecycle             | Locked inputs, original deadline, status transition, state written, outcome of the transaction |
| Ship and action processors   | Identity and already loaded ship, loadout and action values                                    |
| Individual resolver          | Effective interval, input rates, work gained, price paid, decision and next rates              |
| Discovery and cargo services | Thresholds, shared availability and capacity actually used in the decision                     |
| Pilot runner                 | Round, observed state, chosen tool, returned action ID, stated reason and transport outcome    |

A processor must not query inventory to fill out cargo, read the product catalog,
ask the navigation graph for a path, look up a pilot, run a preview, call an
ability, draw random numbers or re-run a validator. Use the result the game already
computed. For example, capture cargo volume where the capacity check knows it. Omit
the reading on an unrelated checkpoint where it was never loaded. A missing reading
and an empty hold have different meanings.

## Get the time right

The [Origin game clock](../../src/Helm/Lib/GameClock.php) projects real UTC onto
game UTC. The worker also has an independent schedule. At 600× a five-minute scan
cycle takes half a real second. A worker polling every five real seconds may see ten
cycles due on one ship. Each deserves its own record, even if all ten records have
nearly identical server timestamps.

| Field                               | Meaning                                                                            |
| ----------------------------------- | ---------------------------------------------------------------------------------- |
| Monolog `datetime`                  | Real time when the log record was created                                          |
| `server_time`, `game_time`, `speed` | One [clock sample](../../src/Helm/Lib/ClockSample.php) at the start of the attempt |
| `interval_start_at`                 | Game time when work or travel for this interval began                              |
| `checkpoint_at`                     | Original game deadline taken from the claimed action before mutation               |
| `effective_at`                      | Game instant the result applies to, possibly earlier if power ran out              |
| `next_checkpoint_at`                | Newly scheduled game deadline, null if there is no next interval                   |
| `game_lag_seconds`                  | Sampled game time minus the original deadline, in game seconds                     |
| `processing_at`, `retry_at`         | Real UTC timestamps for the claim and technical backoff                            |
| `execution_ms`                      | Elapsed real time around the attempted operation, using a monotonic timer          |

Use explicit UTC offsets. Preserve fractional precision on clock samples. Use
seconds for simulated intervals, milliseconds for measured execution, MJ for energy,
MJ per game hour for rates and m³ for volume. Put units in field names where a
number could be confused with a rate. Record probabilities as fractions between zero
and one. Keep full numerical precision in the data and round in reports.

Take the clock sample in the operation that owns time. Pass values to the logger.
`GameClock` itself logs failures and can lazily load its state. Resolving it inside
a logging processor could create a dependency cycle or fail while trying to report a
clock failure. If the clock is unavailable, retain the ordinary error record.

Preserve the original deadline separately. Several handlers advance `deferred_until`
in place. Others clear it or leave the last completion time on the action. A
terminal action with a timestamp has no next checkpoint. An immediate operation
without a scheduled deadline has no scheduling lag.

For example, a worker sampling 12:42:00 game time for a checkpoint due at 12:05:00
is 2,220 game seconds late. At a constant 600× this represents 3.7 real seconds. A
resolution taking 8 ms could still be perfectly healthy. If the speed changed during
the delay, dividing by the current speed does not recover real elapsed time. Record
successful speed changes with both rates and their shared anchor. Use measured real
times for performance comparisons.

### Energy belongs to an interval

A power reading at worker time can be much higher than the power available when the
ship tried to act. Use the timestamp the resolver used. Record separate quantities
for the following.

1. Energy available at the decision instant or committed at the interval start.
2. Planned duration and actual powered duration, including a partial last cycle.
3. Draw, recharge, energy spent and resulting energy. Preserve the values used by
   the operation, including capacity limits.
4. Any payment for the **next** interval and the next recovery deadline.

For [system scans](../../src/Helm/ShipLink/Actions/SystemScan/Resolver.php),
`powerAtStart`, draw, recharge and rates are committed for the interval. The
resolver replaces them with the next quote. Save them before that replacement. For
[route scans](../../src/Helm/ShipLink/Actions/ScanRoute/Resolver.php), the ship
checks available energy at the scheduled checkpoint. For mining and salvage,
[the next cycle is prepaid](../../src/Helm/ShipLink/Actions/AcquisitionCycle.php). A
single generic subtraction between two ship snapshots cannot explain all three.

## Record an attempt and its outcome

Start with one structured event per attempted checkpoint. Include both snapshots in
that event so a reader does not have to pair lines from concurrent workers. A failed
attempt can carry partial inputs and an error. The ordinary failure log still owns
the exception and its stack trace.

1. At claim time, preserve the action ID, due time, technical attempt number and
   worker context. A batch can interleave many ships. Give each attempt a short
   correlation ID, distinct from its action ID.
2. In [ActionResolver](../../src/Helm/ShipLink/ActionResolver.php), capture the
   locked action and the ship built from the locked state. Freeze scalar inputs
   immediately. Holding a second reference to a mutable model loses the before
   snapshot.
3. Let the handler contribute the small set of intermediate values it alone knows. A
   per-attempt collection of plain data is enough. Avoid mutable state shared across
   a worker batch. Use an existing resolver event with the same attempt ID if that
   is simpler than carrying a value back up the stack.
4. Freeze the candidate output after the handler and lifecycle updates, including
   changes to the active order, equipment and next deadline. Do no file I/O on this
   path while holding locks if the data can be emitted after the transaction.
5. Emit the outcome at the boundary that knows whether the changes persisted.
   Logging must be outside the worker's decision to retry. A diagnostic failure
   after a successful commit must never trigger a second attempt.

Use explicit outcomes. A committed action with status `failed` can be an entirely
successful database transaction, for example when the ship ran out of power.

| Outcome       | What the reader may infer                                                                             |
| ------------- | ----------------------------------------------------------------------------------------------------- |
| `committed`   | The owning transaction succeeded. Count the recorded effects once.                                    |
| `rolled_back` | The attempt made no lasting change. Any calculated values describe an attempt only.                   |
| `skipped`     | Claim ownership changed or the operation no longer applied. No work was performed by this attempt.    |
| `unknown`     | The write outcome could not be confirmed. Consult the authoritative state before attributing effects. |

[Helm's transaction helper](../../src/Helm/Database/Transaction.php) can release a
savepoint inside a larger transaction. Only the outer owner can confirm a commit.
When that evidence is unavailable, retain an attempted calculation without claiming
a durable outcome. A log line is never a reason to retry a write.

### Related events

Reuse the existing event names where possible. Record the missing transitions that
explain the intervals between checkpoints.

| Moment                    | Useful evidence                                                                                             |
| ------------------------- | ----------------------------------------------------------------------------------------------------------- |
| Order accepted            | Initial parameters, committed rates, retained work, starting location, upfront charges, first deadline      |
| Order rejected            | Error code, known IDs, operation and conflicting action when known. Some rejections have no new action ID.  |
| Worker pass               | Claimed count, oldest due time among claims, processed phases, retries, releases and time spent             |
| Checkpoint                | Original deadline, before and after, calculation, decision, outcome and next deadline                       |
| Retry                     | Failed attempt ID, reason, delay, whether release succeeded and the real retry time actually saved          |
| Cancel                    | Request time, outstanding prepaid interval, work retained or discarded, final status and released ship slot |
| Power or equipment change | Previous and new settings, item IDs, preserved energy and the first interval affected                       |
| Completion                | Final status, separate gameplay stop reason, totals and final node                                          |
| Speed change              | Real and game anchor, previous and new speed, recorded once after the change succeeds                       |

Today [ActionFactory](../../src/Helm/ShipLink/ActionFactory.php) logs
`action.queued` after its commit.
[ActionCancellation](../../src/Helm/ShipLink/ActionCancellation.php) logs inside its
transaction. The queue logs `action.finished` after resolution returns. Preserve
those distinctions when reviewing existing logs. Player cancellations and immediate
operations do not necessarily pass through the scheduled worker.

The current queue can process multiple phases of an action in one pass. A technical
retry keeps the original game deadline. The [queue rules](../dev/ship-actions.md)
use real delays of 60, 120 and 300 seconds. At 600× even the first delay spans ten
game hours. Count repeated attempts as operational cost. Count only the successful
application of the checkpoint toward search work, cargo or payments.

## What to capture

### Ship

Use a small stable set of fields on every detailed checkpoint. Keep values repeated
when repetition makes one line useful in isolation.

-   Ship ID, pilot ID when needed to join private progress, node ID and active
    action ID. Include coordinates when the operation already has them.
-   Power mode, available and maximum MJ, recharge per hour, output multiplier and
    `power_full_at`. Name the instant at which available power was evaluated.
-   Shield strength, maximum, regeneration and `shields_full_at`. Hull integrity and
    capacity. Preserve the underlying timestamps so an analyst can reconstruct
    recovery between orders.
-   Remaining core life and fitted product and inventory IDs by slot. Capture
    condition, wear and rate changes when relevant. A product identifies a design.
    An inventory ID identifies the actual component.
-   Cargo capacity and any observed used and free volume. Record the item or
    resource change on transfer. Avoid copying an entire manifest every cycle.

Explicitly distinguish the readings for the interval that ended from the rates just
quoted for the next one. This matters after changing power mode, replacing a core or
crossing a scan depth boundary.

### Action

Include the type, status, focus, cycle or leg number, creation time, original
deadline, attempt number and transition. Capture the applicable validated
parameters. Use summaries of action-specific runtime fields. The raw result may
contain all previous discoveries or every completed leg. Repeating that entire array
on every cycle makes a long action progressively more expensive to log.

#### Route scan

Capture intensity, physical node, search source, destination, distance, required
work, gain, work before the check, work at the check and work retained afterward.
Include sweep start, duration, fraction, missed sweeps, chance used for the
decision, whether it succeeded, and any new node and edge IDs.

The [scan resolver](../../src/Helm/ShipLink/Actions/ScanRoute/Resolver.php) already
records cycle and scheduling details. Preserve `scan.cycle_processed`,
`scan.discovery` and `scan.scheduled` as evidence of calculations. Link them to
their attempt. Distinguish a miss from a retune that retains 85% of work, a waypoint
that starts the next leg at zero and a stop with no energy for another cycle. A new
search source does not mean the ship traveled.

Record the actual probability used, without generating an extra roll. Start with the
outcome and omit raw random draws and seeds. See the
[route scan math](../dev/route-scan-work.md).

#### Structural survey and continuous system scan

Both use the action type `survey`. Always record `focus`. For a structural survey
capture work, coverage before and after, newly observed bodies and the reason it
ended.

For a continuous search, follow [both channels](../system-scanning.md) within one
powered interval. Capture the shared depth, draw, recharge, effective rates, powered
seconds and whether the core limited output. For **each** of prospecting and wreck
hunting, capture the following values from
[SystemSearch](../../src/Helm/Discovery/Systems/SystemSearch.php).

-   Pilot, system and search kind. This is where work survives across actions.
-   Saved work at entry, work earned this interval and total at exit.
-   Threshold tested, whether it was crossed and next threshold. On first use,
    capture the initialized threshold, before it can be replaced.
-   Find count, discovery kind and outcome. Distinguish learning of an existing
    shared target from generating a new one when the branch is already known.
-   Discovery time and a stable local identifier for the acquired knowledge. Keep
    hidden thresholds and other pilots' knowledge out of player responses.

A checkpoint that produces no discovery is a data point. It distinguishes slow but
healthy progress from a stalled channel. A mineral discovery and a wreck can occur
in the same cycle. Count their shared energy charge once.

#### Jump

Track intended target and actual leg separately. Include from and to nodes, edge ID,
leg index, distance, departure, planned duration, arrival deadline, power at
departure, MJ charged, core cost and remaining core life. Record the unrounded cost
and the actual change in life. Record any decision to charge for the following leg
separately.

A ship can reach an intermediate node and then fail to afford the next leg. Preserve
the arrival in the trace even if the overall jump failed. For travel reports use
completed legs, including any on partial journeys. See the
[jump resolver](../../src/Helm/ShipLink/Actions/Jump/Resolver.php).

#### Mining and salvage

For [mining](../../src/Helm/ShipLink/Actions/Mine/Resolver.php), record requested
units per cycle, remaining reserves observed under lock, units offered after
clamping, unit volume, free capacity, actual recovered units and remaining stock.
Record which batch failed a space check. The current batch can succeed while the
next batch cannot fit.

For [salvage](../../src/Helm/ShipLink/Actions/Salvage/Resolver.php), capture the
wreck ID, observed availability, selected component and its volume, whether
ownership transferred, and the resulting private reading. Keep the previous
observation time if available. A stale target rejected at submission and a competing
claim during an already paid cycle have different costs.

For both, record the energy prepaid, the interval it bought, whether another
interval was funded and the exact stop reason. Preserve zero quantities. A zero
award after paying is often the most interesting part of a run.

## Example of one checkpoint

This is a proposed JSON excerpt with illustrative values, formatted for reading. The
existing formatter writes one record per line. A standard sensor is about to reach
its first wreck threshold. At the time the worker runs, the following checkpoint is
already overdue too.

```json
{
	"message": "Resolved action 287 for ship 4068",
	"context": {
		"event": "action.checkpoint",
		"run_id": "flight-example",
		"attempt_id": "pass-73-12",
		"ship_id": 4068,
		"action_id": 287,
		"outcome": "committed",
		"clock": {
			"server_time": "2026-12-20T06:26:14Z",
			"game_time": "2027-01-05T23:38:54Z",
			"speed": 600
		},
		"interval_start_at": "2027-01-05T23:23:54Z",
		"checkpoint_at": "2027-01-05T23:28:54Z",
		"effective_at": "2027-01-05T23:28:54Z",
		"next_checkpoint_at": "2027-01-05T23:33:54Z",
		"game_lag_seconds": 600,
		"execution_ms": 8.2,
		"ship": {
			"node_id": 22,
			"power_mode": "normal",
			"power_max_mj": 100,
			"core_life": 712
		},
		"action": {
			"type": "survey",
			"focus": "system",
			"cycle": 216,
			"attempt": 1,
			"status_before": "running",
			"status_after": "running"
		},
		"energy": {
			"powered_seconds": 300,
			"before_mj": 44.780166,
			"draw_mj_per_hour": 16.7775,
			"recharge_mj_per_hour": 10,
			"spent_mj": 1.398125,
			"after_mj": 44.215374,
			"next_draw_mj_per_hour": 16.817928
		},
		"search": {
			"resources": {
				"before": 17.916667,
				"rate": 1,
				"after": 18,
				"threshold": 20,
				"crossed": false,
				"next_threshold": 20
			},
			"salvage": {
				"before": 17.916667,
				"rate": 1,
				"after": 18,
				"threshold": 18,
				"crossed": true,
				"next_threshold": 48
			}
		},
		"discoveries": [{ "kind": "wreck", "module": "ACU Mk I" }]
	}
}
```

The work totals rose by the same amount. Only the wreck threshold was crossed. The
ship spent about 1.40 MJ, recharged about 0.83 MJ, and lost about 0.56 MJ from its
battery. The first wreck belongs at 23:28:54 in game time, ten game minutes before
the worker sampled the clock. The next interval uses a different draw. A read of the
ship at 23:38:54 could not tell us all of that.

## Read the evidence

Start with the JSON file and small queries. For example, given the proposed shape,
this extracts one ship's wreck search history in a single system across any number
of visits. Supply the relevant rotated files in place of `helm.log`.

```sh
jq -r '
  .context
  | select(.run_id == "flight-example" and .event == "action.checkpoint")
  | select(.outcome == "committed" and .ship_id == 4068 and .ship.node_id == 22)
  | select(.search.salvage != null)
  | [.effective_at, .action_id, .action.cycle, .search.salvage.after,
     .search.salvage.threshold, .search.salvage.crossed, .energy.after_mj]
  | @tsv
' helm.log
```

To inspect delayed work, compare game lag and real execution time for the same
attempt. Sort the first column numerically to see the largest delays.

```sh
jq -r '
  .context
  | select(.run_id == "flight-example" and .event == "action.checkpoint")
  | select(.game_lag_seconds != null)
  | [.game_lag_seconds, .execution_ms, .action_id, .attempt_id, .outcome]
  | @tsv
' helm.log | sort -nr
```

### Reports worth building after the first run

1. **Ship history.** Plot battery level and core life over game time. Mark jumps,
   power changes, component swaps and exhaustion. Break the line where evidence is
   missing. Overlay the rate used for the interval and the rate quoted next.
2. **Search progress by system.** Draw separate work and threshold lines for each
   channel. Mark departures, returns and actual discoveries. Compare pilots with the
   same sensor who spread their effort differently. Show total powered hours
   alongside work so equipment changes are visible.
3. **Cost of a route.** For each leg, show work earned, work lost to retuning,
   successful connections and MJ spent. Separate the cost of charting a path from
   the cost of flying it.
4. **Cargo and contention.** Show free volume and actual transfers over time. Group
   attempts by shared target to see who committed first and what each ship paid.
   Keep a distinction between the server's view and what the pilot knew.
5. **Worker behavior.** Compare logical deadlines, game lag, real processing
   durations and checkpoint counts per pass. Measure catch-up after downtime. A
   worker delay can overlap a scheduled interval. Do not add lag from every overdue
   checkpoint to a ship's elapsed travel time.

Join pilot turns to actions by run, ship and returned action ID. A read or wait can
reference the same running order many times. A rejected order may have no action ID.
Preserve the pilot's reported reason and the fields the pilot actually saw. During
the five-pilot experiment, an early summary omitted planets and belts. The game had
found them. A server trace alone could have led us to blame the pilot for missing
information it never received.

For an end-of-run report, record the final decision time and the later time of the
reconciliation read. Label any further observations separately. Sable had completed
147 cycles of the last scan at the final decision, 184 by the history read and 281
when power ran out. All three readings were correct.

## Volume, failures and privacy

The five pilots' histories at the reconciliation read gave us this baseline. These
are completed cycle counters and recorded jump phases. They exclude later work and
do not count every possible attempt, rejection or retry.

| Operation         | Actions | Completed cycles or legs |
| ----------------- | ------: | -----------------------: |
| Route scan        |      88 |                    6,314 |
| System scan       |      50 |                    3,420 |
| Structural survey |       8 |                      162 |
| Jump              |      91 |                      101 |
| Mining            |      51 |                      304 |
| Salvage           |       1 |                        1 |
| **Total**         | **289** |               **10,302** |

One 4 KiB record per completed cycle or leg would use about 40 MiB before
compression, plus lifecycle events, failed attempts and ordinary application logs.
This is a planning estimate. Measure actual bytes per event, disk growth, peak
memory, time spent holding locks and worker throughput with diagnostics off and on.
At 600×, five continuously scanning ships can complete about ten five-minute
checkpoints per real second. Five ships mining in one-minute cycles could complete
fifty. Catch-up writes arrive in bursts.

Prefer complete coverage of a short run to a sample of successful cycles. If volume
becomes a problem, first remove repeated payloads, restrict the run or select whole
ships for tracing. Record any filters. Keep critical application errors visible
independently of diagnostic filters. Daily rotation limits file count, not bytes
written in a day.

Protect the game and the pilots.

-   Default to compact output. Enable detailed traces deliberately in a controlled
    test environment. Store them outside the public web root. Keep raw files out of
    Git, public reports, MCP responses and prompts sent to pilots.
-   Allowlist values. Exclude credentials, nonces, cookies, authorization headers,
    request bodies, SQL text, raw exception arguments and private messages from
    snapshots. Retain existing safe error codes and diagnostic links to the
    appropriate failure event. Use synthetic examples in documentation.
-   Treat even a filtered ship trace as private. Locations, cargo, unseen thresholds
    and other pilots' observations can change how a player acts. An existing log
    file can also contain [browser error reports](../dev/telemetry.md) with
    unrelated sensitive data. Export selected fields from selected events only.
-   The current handler protects against destination failures. Processor and
    snapshot code can fail **before** the handler. A failed projection should fall
    back to IDs and a bounded indication of what was unavailable. Avoid recursive
    logging. Never let an unreadable component, encoding error or full disk change
    an order, consume power twice or initiate a retry.
-   Logs are best effort. A missing line can reflect a filter, process exit,
    rotation or write failure. Reconcile counts against the actual action history
    and final inventories. Flag gaps rather than manufacturing intermediate values.

## First experiment

1. Verify compact mode. Pass a ship and an action to the logger, mutate both after
   the call, then trigger a buffered flush. Check that the logged IDs and diagnostic
   values describe the original instant. Confirm interpolation, zero and null
   values, missing models and ordinary exception handling.
2. Instrument one system scan end to end. Include quiet cycles, a find, a stop, a
   return to the same star and a partial interval ending in depletion. Trace a
   different star in between. Verify independent work, actual rates and energy.
3. Repeat equivalent scheduled work at 1× and 600×. Delay the worker deliberately
   for one run. Match the same logical intervals, power and discoveries while
   allowing different batch sizes and real execution times. Use controlled inputs
   for random decisions. Never add a draw for diagnostics.
4. Cause a rollback and retry on a disposable test world. Include a lost claim and a
   cancellation. Verify only one durable award and no duplicate payment. Test an
   unavailable sink and a failing projection. Compare gameplay results and database
   query counts with tracing off and on.
5. Extend coverage to route scans, jumps, surveys, mining, salvage, refits and power
   changes. Run the [pilot exercise](../../.agents/skills/helm-playtest/SKILL.md)
   with the same manual and starting equipment for everyone. Keep diagnostic records
   inaccessible to the pilots. Compare the pilot debriefs to the recorded causes
   after the last turn.

The first useful deliverable is a set of private JSON lines from which we can answer
the original questions. Decide whether to build charts, add a separate destination
or keep longer archives after measuring a real run. The detached simulator already
has its own recording path. Keep it independent of the live worker and use it to
check explanations against controlled scenarios.
