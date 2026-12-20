# Route scan sweeps

Route scans use rising discovery opportunity during one-hour sweeps. An unsuccessful
crest retunes the scanner, retaining 85% of accumulated work. The waypoint generator
and action scheduler remain the production implementations.

`ScanRoute\Rules` defines operating rates, search difficulty, sweep timing, and
probability. `Handler` starts or resumes a scan. `Resolver` charges each scheduled
checkpoint, adds work, attempts discovery, retunes, and schedules continuation.

## Work and discovery

Work gain is deterministic. Every checkpoint adds `work_per_hour × seconds / 3600`.
There is one random roll for discovery, rather than separate useful-work and
discovery rolls.

The initial tuning uses:

```text
work/hour = 30 × (navigation skill / 0.6)
               × (navigation efficiency / 0.7)
               × (sensor accuracy / 0.7)
               × intensity × mode output
required work = 12 + 20 × connection distance × sqrt(original scan distance)
                     × (5 / effective sensor range)^1.5
                     × (1 + 0.4 × corridor difficulty)
strength = 0.6 × min(1, work / required work)^3
reference chance = max(0.001, strength × (0.25 + 0.75 × sweep fraction^3))
checkpoint chance = 1 − (1 − reference chance)^(checkpoint seconds / 600)
```

The probability reference interval is ten minutes. The normal logical processing
interval is five minutes; the final checkpoint is shortened if needed to meet a
sweep boundary exactly. Chance is evaluated at the interval endpoint. Worker
frequency does not affect results because catch-up drains every logical checkpoint.
Changing the logical interval can affect the endpoint approximation; this is not
continuous-hazard integration.

A missed checkpoint preserves work. A missed crest multiplies work by 0.85 and
starts the next sweep. Discovery reveals a connection immediately, resets work, and
starts a fresh sweep from that discovered node. Reaching the destination fulfills
the action. A revisited node stops continuation. Low probability does not reject or
stop a scan, and there is no per-action cycle cutoff; the processor still bounds the
number of overdue checkpoints drained per invocation.

The original distance scale persists across connections rather than making a long
search cheap merely by splitting it into smaller connections. Catalog sensor range
is a performance scale in difficulty, not a target cutoff. Range and accuracy retain
separate effects; system-survey speed is not a route-speed multiplier. All
coefficients are initial balance choices.

At a fixed operating rate, retention makes crest work approach
`work per sweep / (1 − retention)`. Required work above that plateau cannot reach
full strength but still has a positive discovery opportunity. This provides a
practical time limit instead of a hard range boundary.

## Power and operating changes

Power draw in MJ/hour is:

```text
draw = sensor.rate × intensity² × mode_output²
       × 2^(elapsed_hours × original_distance / effective_sensor_range / 8)
```

Elapsed time is measured at the start of the scheduled interval from the action's
creation timestamp. At the sensor reference distance, draw doubles every eight
hours. Farther targets ramp faster. Retuning and discovering a connection do not
reset this clock. A new action starts a new clock, preserving the existing restart
policy for work and discoveries. There is no artificial draw cap; affordability ends
scanning. No separate start timestamp is added to runtime state.

The sensor catalog sets base draw to DSC 6, VRS 12, and ACU 24 MJ/hour. Intensity is
0.5 for economy, 1 for normal, and 2 for fast. Mode output is 0.7 for efficiency, 1
for normal, and 1.3 for overdrive. Fast scanning costs more power per unit of work.

The [module power balance](../sensors.md#module-power-roles) uses high ACU draw,
efficient sustained DSC scanning, and intermediate VRS draw. ACU's nearby route
scans spend reserves, while distant searches commonly outlast a reference ship's
endurance. Rates belong to sensor products; no extra action fields are needed.

Power is charged at checkpoints using `draw × scheduled seconds / 3600`, against
power available at that checkpoint. Recharge follows the existing ship power system.
Insufficient power fails the action with `ship.insufficient_power`, retaining
discoveries. Scanning does not consume core life. This implementation uses the
existing checkpoint power accounting, not the scratch model's exact continuous
exhaustion timestamp.

Scheduled operating values stay committed through their checkpoint. After it
resolves, current ship equipment and power mode determine the following interval.
Mode changes cannot rewrite overdue recharge. Work and spending survive operating
changes. There are no pulse controls or acquisition-dependent power loads.

## Params, runtime state, and results

Params use `source_node_id` for the origin in both drafts and stored actions. Drafts
set it from the selected ship; the server rejects a submitted origin that does not
match the ship's position. When omitted, the server captures that position. Params
also retain the target and optional intensity. Clients cannot supply operating
values. Distance is not a param. Drafts calculate it from datacore coordinates, and
the backend records the actual origin-to-target distance at launch in
`result.distance_ly` for historical display.

Only eight values are persisted in runtime state:

-   `work` and `sweepStartedAt`: the sweep mechanic.
-   `cycleSeconds`, `workPerHour`, `powerPerHour`, and `requiredWork`: the scheduled
    interval's operating snapshot, including its committed duration and difficulty.
    Keep the captured duration even while it defaults to 300 seconds, so future
    adjustable intervals do not rewrite an interval already underway.
-   `completed` and `spent`: per-action accounting.

Source and discovery depth come from the discovery records. There is no stored miss
history, sweep history, or precomputed future outcome.

Stored results contain `distance_ly`, `discoveries`, `stop_reason`, and an error
when applicable. Each discovery stores only the revealed node and edge IDs.
Unsuccessful checkpoints and retunes append nothing. The scan result uses
`discoveries`; jump results continue using `phases`.

On public reads, `Result` builds `path`, unique `discovered_edge_ids`, and unique
`discovered_node_ids`. Discovery source and requested-target fields are also
calculated from the ordered records and params. These views are not persisted.
`ActionResource` then adds progress calculated from runtime state. Reading or
serializing an action does not write the projections back into its result.

Restarting the same ship/origin/target retains its known path and discoveries.
Existing restart policy is preserved: resource exhaustion retains work; a manual
stop discards work on restart. A new action starts a new sweep and spending total.
Traveling to a new origin starts a new search. Retention depends on action history.

`ActionResource` calculates `result.progress` when read without processing work or
charging power. It reports next-checkpoint chance and cost, work, sweep start,
duration and fraction, retention, cycle count, spending, and stop outcome. The
"Sweep crest in" estimate describes the next crest, not expected discovery time. The
active card animates sweep position only up to the next pending checkpoint. It no
longer uses the old work-model calculator to preview power-mode changes.

Production sweep progress is calculated by PHP. Reusable loadout comparisons are
deferred to
[ship configuration comparison](../../.plans/tasks/ship-02-add-ship-configuration-comparison.md)
in the simulator rather than separate experiment scripts or saved balance tables.

## Draft forecast

`GET /helm/v1/ships/{id}/actions/scan-preview` accepts `source_node_id`,
`target_node_id`, and optional `intensity`, validates ship ownership and origin, and
returns a read-only forecast. The response contains `distance_ly`, `initial_power`,
`maximum_power`, `initial_draw`, `recharge_per_hour`, `stop_after_seconds`, and
`points`. Each point contains `hours`, remaining `power` in MJ, cumulative `chance`,
and instantaneous estimated `draw` in MJ/hour.

`ScanRoute\Preview` initializes a detached action through the same validator and
handler as submission, including retained work and discoveries. It uses production
scan rules and the ship’s current energy, capacity, and effective recharge rate. It
does not run a resolver, roll randomness, advance the clock, save actions, change
the ship, or reveal future nodes. The horizon is twelve hours, ending sooner at
estimated continuous energy depletion. A null stop time means no power stop within
this window, not unlimited endurance.

Stored energy assumes continuous recharge and exponentially increasing sensor draw:
`draw(t) = initial_draw × exp(k × t)` and
`energy(t) = initial_energy + recharge × t − initial_draw × expm1(k × t) / k`, where
`t` is hours and `k = ln(2) × distance / sensor_range / 8`. When recharge fills the
core, excess energy is discarded rather than banked. The curve remains at capacity
until draw overtakes recharge, then falls smoothly. The zero-growth limit uses
constant draw. `stop_after_seconds` estimates when this curve reaches zero; actual
execution still charges and checks affordability at backend checkpoints, so its stop
time can differ. The chart does not plot individual debit/recharge steps.

At each checkpoint before estimated depletion with conditional chance `p`, survival
is multiplied by `1 − p`. The plotted chance is `1 − survival`: the probability of
finding at least the next connection by that time. It is not a full-route completion
estimate. The work and power paths assume no earlier discovery and unchanged
equipment and operating settings. The resulting cumulative chance never falls at a
retune.

The real draft card fetches this forecast and refetches when the target or ship
configuration changes. Loading and errors block confirmation; errors can be retried.
Cancel remains available. The shared `@helm/ui` forecast chart uses three lines:
stored energy in gold (MJ), sensor draw in solid violet (MJ/h), and cumulative
discovery chance in dashed lilac (%). Energy and draw share a numeric left scale
with both units labeled; probability uses the 0–100% right scale. The stats retain
each series' units and update with a time readout on hover, without a floating
overlay. The plot uses the full card width and its forecast's own duration. Hover or
tap inspects values; there is no time scrubber or scenario selector inside the card.
Storybook uses one compact VRS forecast fixture at 8 ly, with normal and narrow
layouts.

## Development reset

On existing development databases, initialize the previously unused sensor rates:

```sh
lando wp eval-file /app/wp-content/plugins/helm/bin/initialize-sensor-scan-rates.php
```

The normal catalog seeder only inserts missing slug/version rows. This one-time
initializer fills NULL rates from the catalog without replacing product IDs,
inventory, or existing rates. Fresh databases receive rates through normal seeding.
An equipped sensor with an uninitialized rate cannot start a new scan. Running
checkpoints retain their captured draw; following checkpoints use the new rate.

There is no migration or dual reader for old scan JSON. Before using this shape on a
development database with older scans, run:

```sh
lando wp eval-file /app/wp-content/plugins/helm/bin/reset-route-scans.php
```

This releases ships referring to scan actions and deletes all scan action history,
including resume memory. Discovered navigation records and other action types remain
intact. The reset runs once when needed; it is not a startup migration.

## Diagnostic logging

Services use `Psr\Log\LoggerInterface`, backed by Monolog. Its
`PsrLogMessageProcessor` interpolates message placeholders while retaining
structured context. JSON logs format each context field on its own line. Context
contains action and ship IDs plus the values relevant to that event. Cycle
diagnostics retain work, discovery chance, discoveries, and cumulative cost; full
parameter dumps and raw random rolls are omitted. Queue creation and final outcomes
are logged at info, cycles and scheduling at debug, scan stops at warning, and
unexpected processing exceptions at error with stack traces. Resolver diagnostics
describe attempted work inside a transaction; `action.finished` records an outcome
after resolution returns successfully.

Local logs go to `tmp/logs/helm-YYYY-MM-DD.log`, also mounted at `/var/log/helm` in
Lando. Each event is one JSON line, including its context and exception details.
Rotation retains seven daily files. Set these in
[`wp-config.php`](ship-action-diagnostics.md#wordpress-configuration) or use the
matching environment variables when the constants are undefined.

-   `HELM_LOG_DIR` selects the output directory. Local sites default to `tmp/logs`.
    Other sites default to stderr.
-   `HELM_LOG_LEVEL` sets the level that flushes the buffer. It defaults to
    `warning`. Standalone Lando sets `debug` to write all records immediately.
-   `HELM_LOG_BUFFER_SIZE` limits retained records before activation. It defaults to
    200 and accepts 1–10,000. Oldest records are dropped when full.

The fingers-crossed handler buffers lower-level records until a trigger arrives,
then writes the retained context and subsequent records. Set `HELM_LOG_LEVEL=debug`
to write all records immediately. Untriggered records are dropped at request/process
end. The buffer does not span WordPress requests, so a failure in a later cron run
cannot recover prior cycles; use immediate debug logging when investigating a scan
over time. Simulation recording remains separate and immediate.

Expected rejection catches log concise reasons; unexpected failures include an
exception and stack trace. API, action execution, batch generation, and CLI catches
are covered. Transaction/view cleanup rethrows and optional DI fallback catches are
left to their callers rather than logging another copy there. Logging output
failures do not fail game execution. Logs are diagnostic output, never action input
or public API data.

## Simulation

`ScanRunner` creates a detached container with memory repositories, seeded random
rolls, a non-persisted Origin, and a no-op event dispatcher. It restores the clock
on success or failure and runs the production action factory and processor.
WordPress transaction wrappers may execute, but no game rows or options are written.

Run a configuration matrix with:

```sh
lando wp eval-file bin/simulate-route-scans.php
```

The `helm/simulate-scan` ability exposes the same runner through REST and MCP to
local administrators. It accepts catalog sensor/core/drive slugs, nav tier, core
life, power mode, initial power, scan and prospective jump distances, intensity,
seed, and 1 to 30 trials. Trials continue until the action finishes. Very distant
sustainable scans can take many checkpoints because low odds no longer stop them. It
returns per-trial outcomes, duration percentiles, remaining power, unchanged scan
core life, and recharge time before a prospective jump, plus the first trial's
diagnostic trace in `history`. Jump wait is a forecast using production propulsion
costs and range, not an executed jump in every trial. The trace is collected from an
in-memory logger; it is never persisted in action records. Other trials use a null
logger. Percentiles include partial and stopped outcomes; inspect completion counts
when comparing builds. Targets beyond the catalog sensor range are accepted;
distance increases search difficulty instead of causing a range rejection.

One seed fixes a generated corridor, while trial index changes discovery rolls. Use
several seeds to compare corridor topology as well as random timing. The simulation
uses catalog definitions and does not accept live ship IDs. Its explicit core-life
fixture can differ from a product's starting life.
