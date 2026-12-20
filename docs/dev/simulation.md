# Simulation

The simulation layer runs the full PHP game loop without a database. Ships, actions,
state, navigation — all backed by in-memory arrays. Tests run in milliseconds. CLI
commands let you inspect ships and run scenarios from the terminal.

## Why

The game engine is built on WordPress: `wp_posts` for ships, `wp_options` for state,
custom tables for actions, inventory, navigation. Every query goes through `$wpdb`.
That's fine in production but painful for testing and design iteration:

-   **Speed.** Database tests take seconds. In-memory tests take milliseconds.
-   **Isolation.** Failed action transactions restore the memory world. No stale
    object cache or leaked state between tests.
-   **CLI access.** Inspect a ship's system readings or run a multi-step scenario
    without standing up a WordPress instance.
-   **Parity testing.** Run the same fixture data through PHP and TypeScript to
    verify both implementations agree.

The simulation doesn't mock the game logic. It replaces the storage layer and runs
the real `ActionFactory`, `ActionResolver`, `ActionProcessor`, `ShipFactory`, and
all ship systems exactly as production does.

## Architecture

```
Production path:
  ShipFactory → WpdbShipStateRepository → $wpdb → MySQL
  ActionProcessor → WpdbActionRepository → $wpdb → MySQL

Simulation path:
  ShipFactory → MemoryShipStateRepository → array
  ActionProcessor → MemoryActionRepository → array
```

Six repository contracts define the storage boundary:

| Contract              | Production                | Simulation                  |
| --------------------- | ------------------------- | --------------------------- |
| `ShipStateRepository` | `WpdbShipStateRepository` | `MemoryShipStateRepository` |
| `ActionRepository`    | `WpdbActionRepository`    | `MemoryActionRepository`    |
| `InventoryRepository` | `WpdbInventoryRepository` | `MemoryInventoryRepository` |
| `ProductRepository`   | `WpdbProductRepository`   | `MemoryProductRepository`   |
| `NodeRepository`      | `WpdbNodeRepository`      | `MemoryNodeRepository`      |
| `EdgeRepository`      | `WpdbEdgeRepository`      | `MemoryEdgeRepository`      |

Plus `LoadoutFactory` (contract) with `WpdbLoadoutFactory` (production) and
`MemoryLoadoutFactory` (simulation).

The `ShipIdentity` interface decouples ship identity from `wp_posts`. Production
uses `ShipPost` (backed by `get_post()`). Simulation uses `MemoryShipIdentity` (a
plain DTO). `ShipFactory` accepts either through `setIdentityResolver()`.

### Simulation\Provider

`Simulation\Provider` re-binds the container. Register it after the normal
providers:

```php
$provider = new \Helm\Simulation\Provider(helm()->getContainer());
$provider->register();  // Rebinds all 6 repos + LoadoutFactory + dependent singletons
$provider->boot();      // Seeds products from catalog JSON into in-memory store
```

It also re-registers dependent singletons (`ShipFactory`, `ActionFactory`,
`ActionResolver`, `ActionProcessor`, `NavComputer`, `NavigationService`) so they
pick up the new bindings instead of cached `Wpdb*` instances.

### Simulation class

The `Simulation` class is the scenario driver. It manages ship creation, action
dispatch, and time advancement:

```php
$sim = helm(Simulation::class);

// Create ships
$ship = $sim->createShip('Pioneer', ownerId: 1);         // At node 1
$ship = $sim->createShipAtNode('Explorer', 1, nodeId: 2); // At node 2

// Dispatch actions
$action = $sim->dispatch($ship->getId(), ActionType::ScanRoute, [
    'target_node_id' => 2,
]);

// Advance time
$result = $sim->advance(3600);           // Advance 1 hour, process ready actions
$result = $sim->processReady();          // Process without advancing
$result = $sim->advanceToNextCheckpoint(); // Inspect the next scan cycle or jump leg
$result = $sim->advanceUntilIdle();      // Jump clock until all actions resolve

// Inspect
$ship = $sim->getShip($shipPostId);      // Rebuild ship from current state
$action = $sim->findAction($actionId);   // Look up an action

// Navigation
$sim->seedGraph('tests/_data/catalog/graph.json');  // Load star catalog
```

`advanceUntilIdle()` finds the next `deferred_until` among pending and waiting
running actions, advances to it, and repeats until no scheduled work remains.
Dispatch subsequent scan or jump actions separately. Use `advanceToNextCheckpoint()`
to inspect discoveries and ship positions between phases. Overdue checkpoints still
use the shared processor’s catch-up behavior.

A sustained System Scan has no scheduled end. Use `runFor()` to simulate a fixed
duration and stop the scan before calling `advanceUntilIdle()`. The latter throws if
it encounters a sustained scan.

## CLI Commands

### `wp helm sim ship`

Inspect a simulated ship's system readings. Creates a ship with the default loadout
and dumps power, shields, propulsion, sensors, hull, and position.

```bash
wp helm sim ship
wp helm sim ship --format=json
```

Table output:

```
═══════════════════════════════════════
  SIMULATED SHIP: Pioneer
═══════════════════════════════════════

▸ POWER
  Current Power   100.0 / 100.0
  Regen Rate      10.0 /hr
  Output Mult     1.00
  Core Life       750

▸ SHIELDS
  Strength        100.0 / 100.0
  Regen Rate      10.0 /hr

▸ PROPULSION
  Perf Ratio      1.00
  Comfort Range   7.0 ly
  Jump (5 ly)     18000s (5.0h)  cost: 5.0 core

▸ SENSORS
  Range           5.0 ly
  Scan (3 ly)     90s (0.0h)  cost: 6.0 power

▸ HULL
  Integrity       100 / 100

▸ POSITION
  Node            1
```

JSON output returns the same data as a structured object, useful for piping into
`jq` or comparing outputs.

### `wp helm sim run`

Run a scenario file through the real PHP game code. Reads the same JSON format as
the TS workbench `scenario` command. Each action is dispatched, time advances until
it resolves, and a state snapshot is captured.

```bash
wp helm sim run resources/packages/workbench/data/scenarios/scan-and-jump.json
wp helm sim run resources/packages/workbench/data/scenarios/jump-chain.json --format=json
```

Table output shows a timeline: initial state, then each action with its result and
all ship states:

```
═══════════════════════════════════════════════════════════════
  SCENARIO: Scan and Jump
═══════════════════════════════════════════════════════════════

  Ship at Sol scans toward Proxima Centauri, then jumps along
  the discovered edge.

▸ t=0s (0.0h) — INITIAL STATE
  explorer      power: 100/100  shield: 100/100  hull: 100/100  core: 750  node: 1

▸ t=90s (0.0h) — scan_route → explorer
  Result: success, edges: 1
  explorer      power: 94/100  shield: 100/100  hull: 100/100  core: 750  node: 1

▸ t=5490s (1.5h) — jump → explorer
  Result: success, dist: 1.30 ly
  explorer      power: 89/100  shield: 100/100  hull: 100/100  core: 749  node: 2
```

The JSON output includes the full timeline array with all ship snapshots at each
step, suitable for automated comparison.

### Scenario JSON format

Scenarios define ships and a sequence of actions:

```json
{
	"name": "Scan and Jump",
	"description": "Ship at Sol scans toward Proxima Centauri, then jumps.",
	"masterSeed": "helm",
	"ships": {
		"explorer": {
			"hull": "pioneer",
			"core": "epoch_s",
			"drive": "dr_505",
			"sensor": "vrs_mk1",
			"shield": "aegis_delta",
			"nav": "nav_tier_3",
			"node": 1
		}
	},
	"actions": [
		{
			"ship": "explorer",
			"type": "scan_route",
			"params": { "target_node_id": 2 }
		},
		{
			"ship": "explorer",
			"type": "jump",
			"params": { "target_node_id": 2 }
		}
	]
}
```

The PHP `sim run` command currently supports `scan_route` and `jump` action types.
The TS workbench supports the same format with additional action types for combat
scenarios.

Ships are created at the specified `node` (default 1). The navigation graph is
loaded from `tests/_data/catalog/graph.json` (275 systems within 10 ly of Sol).

## Testing

### Codeception simulation module

`Tests\Support\Helper\Simulation` is enabled in the Wpunit suite. Extend
`WPTestCase` imported with `use lucatume\WPBrowser\TestCase\WPTestCase;` and access
its methods through `$this->tester`. The module installs the in-memory repositories,
seeds products, freezes time, and records events through a fake dispatcher. It
restores the previous service instances and clock after the test. Origin
configuration uses WordPress options and is cleaned up by WPLoader's test
transaction.

```php
$this->tester->haveSimulation('exploration-seed');
$this->tester->haveSimulationNode(0.0);
$this->tester->haveSimulationNode(20.0);
// A test-only range override makes a long, multi-waypoint corridor scannable.
$this->tester->haveSimulationProduct('vrs_mk1', ['range' => 30.0]);
$this->tester->haveSimulationRolls(...array_fill(0, 50, 0.0));
$ship = $this->tester->haveSimulationShip('Explorer');
$scan = $this->tester->dispatchSimulationAction(
    $ship->getId(),
    ActionType::ScanRoute,
    ['target_node_id' => 2],
);
$this->tester->advanceSimulationToNextCheckpoint();
$scan = $this->tester->grabSimulationAction($scan->id);
$this->tester->advanceSimulationUntilIdle();
$scan = $this->tester->grabSimulationAction($scan->id);
$path = $scan->result['path'];
$jump = $this->tester->dispatchSimulationAction(
    $ship->getId(),
    ActionType::Jump,
    [
        'from_node_id' => $path[0],
        'target_node_id' => $path[count($path) - 1],
        'route' => $scan->result['discovered_edge_ids'],
    ],
);
$this->tester->advanceSimulationToNextCheckpoint();
$ship = $this->tester->grabSimulationShip($ship->getId());
$this->tester->setSimulationCoreLife($ship->getId(), 0);
```

`advanceSimulation($seconds)` advances an explicit interval;
`processSimulationReadyActions()` processes work at the current clock.
`grabSimulationNode($id)` retrieves a generated waypoint.

Navigation consumes the `RandomSource` interface. Production binds
`NativeRandomSource`; simulation binds `SimulationRandomSource`, whose seeded
sequence is independent of PHP's global random state. `haveSimulationRolls()`
replaces the next scripted rolls; seeded rolls resume when the script is consumed.

`bin/test-wpunit` rebuilds actor methods before each run.

### ExplorationTest

`tests/Wpunit/Simulation/ExplorationTest.php` exercises generated routes through
real scan and jump handlers. It verifies incremental public discoveries, private
scan state, owner-specific edges, waypoint reuse, per-leg position and core costs,
partial scans followed by further exploration, overdue processing, reverse routes,
and failure at the last reached waypoint when the core is depleted. Continuation
rolls are scripted; waypoint generation and route validation are real. Completed and
failed scans retain private runtime state for debugging, including the last resolved
cycle and continuation decision. Terminal action status prevents that history from
being used to resume execution. Runtime state remains excluded from REST resources
and broadcasts. The long-distance fixture raises sensor range without changing the
production catalog.

```bash
bin/test-wpunit Simulation
```

### SimulationTest

End-to-end tests that prove the game loop works without database I/O. Located at
`tests/Wpunit/Simulation/SimulationTest.php`.

```bash
bin/test-wpunit --filter SimulationTest
```

Covers: ship creation, default loadout, starting position, power state, ship
rebuild, scan route dispatch and resolution, time advancement, `advanceUntilIdle`,
multi-step scan-then-jump, graph seeding.

Each test uses `haveSimulation()`, seeds a minimal two-node graph, and runs through
the `Simulation` class. Game entities use in-memory repositories; no ship posts are
created.

### ContractTest

Data-driven tests that verify PHP ship systems produce correct values from shared
JSON fixtures. Located at `tests/Wpunit/Simulation/ContractTest.php`.

```bash
bin/test-wpunit --filter ContractTest
```

Fixtures live in `tests/_data/fixtures/ship-state/`:

| File              | Cases | Systems tested                                                               |
| ----------------- | ----- | ---------------------------------------------------------------------------- |
| `power.json`      | 6     | `getCurrentPower`, `getRegenRate`, `getOutputMultiplier`                     |
| `shields.json`    | 4     | `getCurrentStrength`, `getRegenRate`                                         |
| `propulsion.json` | 4     | `getJumpDuration`, `calculateCoreCost`, `getPerformanceRatio`, `getMaxRange` |
| `sensors.json`    | 4     | `getRange`, `getRouteScanDuration`, `getRouteScanCost`                       |
| `combined.json`   | 2     | Cross-system snapshots                                                       |

Each fixture specifies a `state` (partial ShipState), `loadout` (product slugs),
`now` (unix timestamp), and `expected` values. PHP tests use
`assertEqualsWithDelta($expected, $actual, 0.01)`.

### Cross-platform parity

The same fixture files drive TypeScript tests in
`resources/packages/holodeck/src/systems/contract.test.ts`. Fixtures with
`"skip_ts": true` test PHP-only features (power modes). When both suites pass
against the same fixtures, the math is verified across both implementations.

```bash
# PHP
bin/test-wpunit --filter ContractTest

# TypeScript
bun run test -- --filter contract
```

## File reference

### Simulation runtime

Memory implementations live in `Simulation/Memory/`; providers and scenario drivers
stay in the simulation root. System findings are registered under
`Discovery/Systems`, while mining and salvage have separate `ShipLink/Actions/Mine`
and `ShipLink/Actions/Salvage` implementations. Both use `Logistics/CargoSpace`,
rebound to the memory repositories by the simulation provider. See the
[system discovery integration review](system-discovery-review.md) for those
boundaries.

| File                                                       | Role                                                  |
| ---------------------------------------------------------- | ----------------------------------------------------- |
| `src/Helm/Simulation/Environment.php`                      | Builds a detached simulation container                |
| `src/Helm/Simulation/Provider.php`                         | Binds memory implementations and shared game services |
| `src/Helm/Simulation/Simulation.php`                       | Creates ships, dispatches actions and advances time   |
| `src/Helm/Simulation/ScanRunner.php`                       | Runs bounded route scan comparisons                   |
| `src/Helm/Simulation/Memory/MemoryShipIdentity.php`        | Ship identity without a WordPress post                |
| `src/Helm/Simulation/Memory/MemoryShipRegistry.php`        | Allocates player and derelict ship identities         |
| `src/Helm/Simulation/Memory/MemoryShipStateRepository.php` | In-memory ship state                                  |
| `src/Helm/Simulation/Memory/MemoryActionRepository.php`    | In-memory actions and queue claims                    |
| `src/Helm/Simulation/Memory/MemoryInventoryRepository.php` | In-memory inventory                                   |
| `src/Helm/Simulation/Memory/MemoryProductRepository.php`   | In-memory product catalog                             |
| `src/Helm/Simulation/Memory/MemoryNodeRepository.php`      | In-memory navigation nodes                            |
| `src/Helm/Simulation/Memory/MemoryEdgeRepository.php`      | In-memory navigation edges                            |
| `src/Helm/Simulation/Memory/MemoryUserEdgeRepository.php`  | Player-known route edges                              |
| `src/Helm/Simulation/Memory/MemoryDiscoveryRepository.php` | Private observations, study work and shared reserves  |
| `src/Helm/Simulation/Memory/MemorySystemCatalog.php`       | Seeded candidates from detached star identities       |
| `src/Helm/Simulation/Memory/MemoryLoadoutFactory.php`      | Builds loadouts from memory repositories              |

### Contracts

| File                                                   | Role                         |
| ------------------------------------------------------ | ---------------------------- |
| `src/Helm/ShipLink/Contracts/ShipStateRepository.php`  | Ship state storage interface |
| `src/Helm/ShipLink/Contracts/ActionRepository.php`     | Action storage interface     |
| `src/Helm/ShipLink/Contracts/LoadoutFactory.php`       | Loadout building interface   |
| `src/Helm/Inventory/Contracts/InventoryRepository.php` | Inventory storage interface  |
| `src/Helm/Products/Contracts/ProductRepository.php`    | Product catalog interface    |
| `src/Helm/Navigation/Contracts/NodeRepository.php`     | Navigation node interface    |
| `src/Helm/Navigation/Contracts/EdgeRepository.php`     | Navigation edge interface    |
| `src/Helm/Ships/ShipIdentity.php`                      | Ship identity interface      |

### CLI

| File                          | Role                                     |
| ----------------------------- | ---------------------------------------- |
| `src/Helm/CLI/SimCommand.php` | `wp helm sim ship` and `wp helm sim run` |

### Tests

| File                                         | Role                                    |
| -------------------------------------------- | --------------------------------------- |
| `tests/Wpunit/Simulation/SimulationTest.php` | End-to-end simulation tests             |
| `tests/Wpunit/Simulation/ContractTest.php`   | Fixture-driven parity tests             |
| `tests/Support/Helper/FixtureLoader.php`     | JSON fixture loading utility            |
| `tests/Support/Helper/SystemBuilder.php`     | Builds system objects from fixture data |
| `tests/_data/fixtures/ship-state/*.json`     | Shared cross-platform fixtures          |

### Scenarios

Scenario files live in `resources/packages/workbench/data/scenarios/`. Both the PHP
`wp helm sim run` and TS `bun run wb scenario` commands consume the same format.

## Stub convention

In-memory repositories implement every method on their contract. Methods the
simulation doesn't exercise throw `BadMethodCallException`:

```php
throw new \BadMethodCallException('MemoryActionRepository::deleteOldCompleted() is not implemented.');
```

If the simulation hits one, it means a code path needs wiring — loud and specific
rather than a subtle wrong-answer bug. As scenarios expand to cover more game
mechanics, the stubs get replaced with real implementations.

### Continue a world across actions

One simulation environment retains ships, cargo, knowledge, shared depletion and
active actions across repeated dispatch and time-advance calls. Scenario actions
execute in that same world. A fresh CLI invocation creates a fresh world; its seed
reproduces initial contents, not accumulated history. Save/load support is planned
in
[Save and resume simulation worlds](../../.plans/tasks/sim-01-save-and-resume-simulation-worlds.md).

Mining and salvage now repeat through the production action processor. Every
acquisition checkpoint rechecks the locked target and retains earlier awards.
Scenarios can use `run_for_seconds` for scanning, mining or salvage to advance to a
bounded horizon and stop the operation, or omit it to run recovery until it ends.
The canonical system-discovery scenario mines a full pocket over multiple cycles,
then lets another pilot encounter the exhausted deposit and stripped wreck.

## Action transaction parity

Action creation, checkpoints and cancellation use the
`Database\Contracts\Transactions` boundary. Production delegates to the existing SQL
transactions and savepoints. The simulator uses nested memory checkpoints across
action, ship, inventory, discovery, navigation and identity stores. Rollback
restores existing model references, collections and allocation counters without
copying repository services. A failed recovery keeps earlier committed acquisitions
and discards only the failed checkpoint's changes.

Ship row contention uses `LockUnavailableException`. The queue releases the claim
and retries on its next processing pass. It preserves the original logical
checkpoint deadline, so retrying cannot move the work interval or charge it twice.
Persistence failures remain errors and roll back the complete checkpoint.
