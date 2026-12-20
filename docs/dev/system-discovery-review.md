# System discovery integration review

Production and simulation use the same action handlers, discovery service, candidate
generator and repository contracts. The simulator replaces persistence and ship
identity allocation; it does not contain a second set of scan equations.

## Code organization

-   `Discovery/` retains the existing star-visit service: first arrivals, visit
    counts and known-space status. Nodes and edges remain in `Navigation/`.
-   `Discovery/Systems/` owns recorded system findings and their storage contracts.
    `DiscoveryService` records server-selected findings and looks up known targets
    using owner and node IDs. It does not accept a Ship or perform scan progression.
    `Generation/` contains seeded candidates and the derelict starting blueprint.
-   `ShipLink/Actions/SystemScan/` owns continuous scanning: work accumulation,
    discovery thresholds, interval energy accounting and stopping.
-   `ShipLink/Actions/Mine/` owns mining, including locking and consuming shared
    deposits. `ShipLink/Actions/Salvage/` owns wreck eligibility, stripping and
    transferring actual equipment. Each has its own validator, handler, resolver,
    rules, Params and Result value objects.
-   `Logistics/CargoSpace` shares volume and capacity accounting across both
    actions. It counts resources and loose equipment at an inventory location using
    IDs and an explicit capacity; it does not accept a Ship or throw action-specific
    errors.
-   `AcquisitionCycle` shares only recovery scheduling and terminal outcomes. Each
    resolver owns availability checks and acquisition. Recovery results accumulate
    rewards and prepaid energy without storing empty cycle records.
-   `SystemOperationValidator` shares system-location and known-target checks. The
    discovery service returns missing targets as null; the action layer chooses the
    appropriate action error.
-   `SalvageEligibility` stays in `Discovery/Systems/` because both recording an
    observation and recovering a wreck need the same availability rule.
-   `Simulation/Memory/` contains the memory adapters, ship identities, registry and
    loadout factory. Simulation orchestration stays at the simulation root.

Actions intentionally own their gameplay orchestration. There is no RecoveryService
or combined recovery action implementation. Logistics owns only the cargo-space
rules already shared by two operations. Extract further services when another caller
or a clearer shared responsibility justifies one. The existing Discovery domain
registers both visit and system-finding services. Ship action contracts, repository
contracts and the REST route are unchanged.

## Repository boundaries

| Contract                                          | Production              | Simulator                 |
| ------------------------------------------------- | ----------------------- | ------------------------- |
| `Discovery\Systems\Contracts\SystemCatalog`       | WpdbSystemCatalog       | MemorySystemCatalog       |
| `Discovery\Systems\Contracts\DiscoveryRepository` | WpdbDiscoveryRepository | MemoryDiscoveryRepository |
| InventoryRepository                               | WpdbInventoryRepository | MemoryInventoryRepository |
| Action and ship state repositories                | Existing Wpdb adapters  | Existing memory adapters  |

The generator describes stable starting objects. The scan resolver selects eligible
objects; DiscoveryService records them and materializes shared deposits or actual
unowned ships only when needed. The repository stores private observations, private
focus work and shared world changes separately. Persisted resource identity and
reserves override a regenerated candidate; changing balance cannot refill a depleted
pool.

ActionFactory validates under the ship state lock. System scanning uses its own
multiphase handler, resolver and cancellation handler; mining and salvage retain
separate repeating acquisition handlers with per-cycle target locks. Runtime holds
scheduled interval values and action totals. Results append discoveries only when
something is found. Restarting loads retained focus work, so the depth ramp cannot
be reset by stopping.

The mining and salvage resolvers execute their own operations and use the shared
Logistics capacity rules. DiscoveryService does not perform those ship operations.
Production and simulation rebind CargoSpace along with its repository dependencies,
so both environments use the same rules without leaking production repositories.

SQL adapters use current locking reads after waiting for system or target locks.
This prevents stale snapshots under REPEATABLE READ. Recovery transfers the actual
inventory instance, rechecks wreck eligibility and cargo capacity, and atomically
consumes shared quantities. Private observations do not refresh remotely when a
competitor consumes a reward.

## Simulator comparison

All runs use Sol, the same seed, Epoch-S, normal mode, 100 MJ initial reserves and
10 MJ/h recharge. Each row changes only sensor and focus. Every run continues to
power exhaustion; first-find energy is gross scanner consumption, not net battery
loss. Times are quantized to five-minute discovery checkpoints.

| Focus     | Sensor | First finding | Energy to first finding | Exhaustion |
| --------- | ------ | ------------: | ----------------------: | ---------: |
| survey    | VRS    |        50 min |                 8.45 MJ |    20.22 h |
| survey    | DSC    |        60 min |                10.13 MJ |    23.41 h |
| survey    | ACU    |        70 min |                18.93 MJ |    11.57 h |
| resources | VRS    |       120 min |                20.56 MJ |    23.41 h |
| resources | DSC    |        90 min |                15.44 MJ |    19.39 h |
| resources | ACU    |       175 min |                48.03 MJ |    12.28 h |
| salvage   | VRS    |       180 min |                 31.3 MJ |    23.41 h |
| salvage   | DSC    |       260 min |                45.25 MJ |    28.49 h |
| salvage   | ACU    |       120 min |                33.37 MJ |    10.01 h |

VRS wins the first survey finding, DSC the first resource finding, and ACU the first
salvage finding. ACU's salvage speed trades against energy: it uses slightly more
gross energy than VRS to reach that first wreck and exhausts earlier. DSC also
reaches more resource study depth before exhaustion than VRS (27.15 versus 23.41
study hours). This is initial balance, not a universal ranking of ship builds.
Existing route-scan formulas and route product fields are unchanged.

The canonical CLI scenario now uses sustained focuses followed by separate mining
and salvage actions. Both pilots discover the same pocket and actual wreck; only one
receives the original module. Mining repeats until the shared pocket is exhausted.
Use `run_for_seconds` to stop a simulated scan or recovery operation at a fixed
horizon rather than waiting for exhaustion. See the
[playtesting guide](system-discovery-prototype.md).

## Value objects and errors

Mine params capture `node_id`, `discovery_key` and requested `quantity`. Salvage
params capture `node_id` and `discovery_key`; quantity is not accepted. Scan params
capture `node_id` and `focus`. Launch validation rejects unknown fields and invalid
types before normalization, then persists resolved defaults so intent cannot change
between checkpoints or when a default is retuned.

Each action owns Params and Result objects using the established fromArray/toArray
pattern. Results contain only backend-produced quotes, observations and outcomes.
They preserve the existing REST error at `result.error`, including error-only
results, zero quantities and empty lists. ActionException/WP_Error conversion and
Action::fail remain the common error path; there is no new error format.

## Verification coverage

The old direct Ship survey implementation and mining stub are removed. System
operations require the scheduled lifecycle, so callers cannot bypass its rules. A
database test verifies that 24 resource checkpoints reach the same two-hour
threshold as memory; retained-work writes avoid six-decimal SQL truncation.

Action-level simulator tests cover empty checkpoints, focus-specific winners,
private and shared knowledge, retained work, changing focus, increasing draw,
restart costs, delayed catch-up versus incremental processing, committed mode
changes, partial-cycle exhaustion, post-stop recharge and long runs. Recovery
coverage includes final-unit competition, component identity, guarded transfers,
multiple components, moved wrecks, capacity limits, rejected busy submissions, wrong
locations and repeated processing. Database-backed tests exercise the same
contracts, owner-scoped REST reads, quotes and ability submissions.

Earlier independent database concurrency checks covered simultaneous discovery,
same-pilot ships, final ore units and the last module. Those checks exercised the
shared materialization/recovery paths; they do not substitute for the newer
continuous-action pacing tests.

## Development state

The game is unreleased. The local game data was reset and rebuilt from schema
version **1**, including fresh products, stars and a new Aurora at Sol. There is no
catalog backfill or old-action JSON compatibility path. Browser clients need a
reload and **Settings → Sync Datacore**, which clears and replaces map records.
WordPress users and local deployment configuration remain available.

The local game still runs at normal speed. Time acceleration was explored and left
out; use the simulator to advance hours or days while evaluating these rules. A
future local clock must keep gameplay, browser estimates and infrastructure leases
consistent rather than shortening individual durations independently.

Broader resource rarity, deeper salvage content, 24–48-hour hold-filling mining,
player wreck rights, alien technology and active/passive PvP detection remain
explicit follow-up design work.

Current checks: 993 PHP tests, 1,206 JavaScript tests, PHPStan, PHP/JS lint,
TypeScript and the production build pass. The live modal opens from Sol's star
context menu, offers all three focuses, and displays the server's matching rates. No
action was started on the fresh Aurora during that UI check.

Manual multi-pilot browser and production-database checks are recorded in the
[end-to-end review](system-discovery-e2e-review.md), including two integration fixes
and the known deferred route-cancellation UI.

## System scan drafts and structural completion

The star menu now offers System Scan at the ship's current system. It drafts the
existing survey action rather than submitting immediately. Structural surveys find
only planets and belts and fulfill at completion. Completion is derived from private
observations against the current catalog, with a committed survey checkpoint
required even for empty structure. No new stored completion flag or schema change is
needed. Incomplete surveys retain their work and can resume.

Once charted, the menu offers resource and salvage scan drafts. Focused scans remain
continuous and keep their existing independent backend eligibility. View system
opens recorded discoveries and cargo. Recovery rows create drafts and close the
modal; confirmation is the only action submission step.

System-scan draft estimates come from the dedicated read-only
`/ships/{id}/actions/system-scan-preview` endpoint, which uses the real validator,
private retained work, current fitted ship and shared rate rules. Request keys and
abort signals keep old estimates out of a newly selected draft. The menu receives
ship identity explicitly because its Three.js Html overlay has a separate React root
and cannot read ShipProvider context.

Browser checks used a temporary account and system, not the existing player: initial
draft without a queued action, dedicated preview requests, confirmation, automatic
structural completion, replacement menu options, resource discovery, a separate
records modal, recovery drafting, and cancellation without submission. Screenshots
are in the ignored `artifacts/system-scan-drafts/` directory. Those fixtures and
authentication files were removed after verification.
