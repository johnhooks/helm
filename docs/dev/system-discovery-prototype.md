# System discovery and recovery

Open the [local bridge](https://helm.lndo.site/wp-admin/admin.php?page=helm). At the
current star, choose **System Survey** to chart planets and belts. The survey
completes automatically, then its menu option disappears. **System Scan** is
available immediately. It searches for deposits and wrecks at the same time. Review
both rates and the single power draw in the draft. Confirm to begin or cancel
without spending power.

The next update is a five-minute checkpoint. **Stop scanning** retains completed
work in both searches. Power depletion also credits the powered part of the last
interval. A pilot must start another scan after recharging. A discovery never stops
the scan. VRS leads broad surveying, DSC favors minerals and ACU favors wrecks. See
[system scanning](../system-scanning.md).

**View system** opens known objects and recovery controls. Remote records are
read-only. All views show the pilot's last observation, which may be stale.
Reopening or returning to a tab reloads saved readings. A recovery draft still
requires confirmation.

## Current content and limits

A find reveals active shared supply or generates a new object. An ore pocket holds
30–80 units of iron, copper or nickel. Each new wreck holds one of the three Mk I
sensors. A pilot cannot rediscover an exhausted pocket or stripped wreck. Previous
records remain available.

Mining repeats every 60 seconds, costs 2 MJ per cycle and recovers up to ten units
per cycle. Salvage repeats every 60 seconds, costs 3 MJ per cycle and transfers one
existing component per cycle. Both stop on exhaustion, unavailable targets, lack of
cargo space, insufficient power for another cycle, or a player stop. Each cycle is
prepaid; a contested or interrupted cycle is not refunded. These are recovery
prototypes. The goal of filling a starter hold over 24–48 hours requires a separate
mining balance change.

## Implementation boundaries

The existing Discovery domain records star visits. Its `Systems` namespace owns
private system findings and seeded contents; navigation still owns nodes and edges.
Separate SystemScan, Mine and Salvage action resolvers own scan progression,
consuming deposits and transferring salvage. Each owns Params and Result value
objects. Shared cargo-space accounting lives in Logistics. The discovery service
records and looks up findings using owner and node IDs; ship-specific orchestration
remains in the action layer. See the
[integration review](system-discovery-review.md) for the class layout.

## Action contracts

```json
{"type":"survey","params":{"node_id":377,"focus":"survey"}}
{"type":"survey","params":{"node_id":377,"focus":"system"}}
{"type":"mine","params":{"node_id":377,"discovery_key":"<known-deposit-key>","quantity":10}}
{"type":"salvage","params":{"node_id":377,"discovery_key":"<known-wreck-key>"}}
```

Submit through `POST /helm/v1/ships/{id}/actions`. An omitted focus defaults to
`survey`. Launch persists that resolved focus; mining likewise captures its default
per-cycle quantity of ten. Unsupported fields or focuses, wrong locations and busy
ships are rejected before value-object normalization. Mining and salvage remain
distinct actions, with separate launch and completion implementations. Their result
value objects preserve the same standard `result.error`. Stop scanning or recovery
through `POST /helm/v1/actions/{actionId}/cancel`. Jump cancellation remains
unsupported.

A discovery key is a stable, opaque object identity within its system. Together,
`node_id` and `discovery_key` link private knowledge to the shared deposit or wreck.
The server checks pilot knowledge, target kind, location and current availability;
knowing a key is not authorization and the key does not encode a reward quantity.

Every acquisition checkpoint locks and rereads the shared target inside its action
transaction. Mining takes at most the remaining units. Salvage rechecks the actual
wreck and transfers an existing inventory item. A competing pilot can consume a
target between checkpoints; the next checkpoint then stops without another award or
reschedule. Prior acquisitions remain in cargo and accumulated results. Locks are
released at commit, and no future resources are reserved. See
[Database locking for shared resources](database-locking.md) for the lock order and
checkpoint retry policy.

Recovery results store the cycle duration (`cycle_seconds`), per-cycle `power_cost`,
`continuous`, `completed_cycles`, total prepaid `spent_power`, accumulated quantity
or item identities, and `stop_reason`. No checkpoint history or duplicate runtime
accounting is stored. Exhaustion fulfills the action; `player_stopped`,
`cargo_full`, `power_depleted`, or `target_unavailable` finish it as partial.
Unexpected failures still use the common error format.

Scan params hold intent. Private runtime state holds the scheduled interval's cycle
length, work rate, draw, recharge and starting energy, plus completed-cycle and
spent-energy totals. Private retained work lives in one row per player, system and
study. System Scan also keeps one shared depth row. Results contain current study
work, operating rates, energy spent, actual discoveries and the stopping reason. A
completed structural survey includes `survey_complete: true` and
`stop_reason: "survey_complete"`. Empty checkpoints create no history records.
Failed actions use the normal action error result.

`GET /helm/v1/ships/{id}/exploration?node_id={node}` is read-only and owner scoped.
It returns historical observations, private `survey_complete`, recovery quotes and
per-focus scan quotes using retained work. Known deposits retain the original
`remaining_units` alongside any subsequent `last_observed_units`. Hidden targets and
thresholds stay private. The UI uses backend rates rather than duplicating
equations.

System-scan drafts call `GET /helm/v1/ships/{id}/actions/system-scan-preview` with
`node_id` and `focus`. This validates an ephemeral command using the same validator
and rate rules as execution and returns cycle timing, work rate, draw, retained
work, available power, capacity, recharge, and structural completion. It creates no
action and spends no energy. The draft waits for a matching preview before enabling
Confirm; obsolete focus/configuration requests are aborted. The system-records
request remains separate from scan estimation.

The `survey-system`, `system-discoveries`, `mine-deposit` and `salvage-wreck`
abilities expose the same services. `survey-system` accepts the optional focus.

## Development setup and simulation

The unreleased database is schema version **1**. Recreate local game data when
changing its shape; there is no action JSON migration or catalog backfill. A fresh
setup creates tables and seeds products from `data/products`.

```bash
lando wp helm db migrate
lando wp helm product seed
lando wp helm sim run /app/wp-content/plugins/helm/tests/_data/scenarios/system-discovery-and-salvage.json --format=json
```

The scenario runs a survey, a combined scan, recovery and a second pilot’s
independent scan. Survey steps can specify `run_for_seconds`; the simulator advances
to that horizon and stops any still-active scan. Without a horizon it runs until
power exhaustion. The detached simulator uses the production rules with memory
repositories and never changes the local player's ship, world state or event stream.

The ship panel loads loose resources and equipment through the owner-protected
`GET /helm/v1/ships/{id}/cargo-items` endpoint. Cargo is independent of the viewed
system and remains available while traveling.

Manual gameplay scenarios and current pacing observations are in
[system-scan playtests](../../tests/_data/scenarios/system-scan-playtests/README.md).
