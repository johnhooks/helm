# ShipLink Architecture

Design document for the ship system architecture. ShipLink is the starship interface - the abstraction through which all ship interactions occur.

## Overview

```
Controller / Worker
       │
       ▼
ActionProcessor (orchestrates)
       │
       ├── ShipFactory::build(postId) → ShipLink
       │       └── Loads ShipPost (identity) + ShipSystems (state)
       │       └── Builds and wires all System classes
       │
       ├── ShipLink::process(Action) → ActionResult
       │       └── Systems provide read-only queries and calculations
       │       └── Ship mutates ShipSystems directly
       │       └── Each system contributes to result
       │
       ├── ShipSystemsRepository::save(systems)
       │
       └── Maybe queue follow-up action
       │
       ▼
ActionResult returned to caller
```

## Core Components

### Ship creation and state

`wp helm ship create` checks that the owner exists and has no published
ship. [CelestialService](../../src/Helm/Celestials/CelestialService.php)
resolves the published star with slug `sol`, checks its catalog identity
and looks up its navigation node. Node IDs depend on the seed order.
An unavailable starting system stops creation.

The [ship command](../../src/Helm/CLI/ShipCommand.php) creates the ship
post, assigns its UUID, inserts the initial state at Sol and fits the
starter equipment before publishing. These writes share a transaction.
Derelicts and simulations supply their own starting nodes.

-   [ShipPost](../../src/Helm/Ships/ShipPost.php) wraps the WordPress
    post with the name, UUID and owner.
-   [ShipState](../../src/Helm/ShipLink/Models/ShipState.php) tracks the
    operational values in `helm_ship_state`, including the navigation
    node, pending action, hull, power and shields.
-   `helm_inventory` holds the fitted components and loose cargo.

### ShipFactory

[ShipFactory](../../src/Helm/ShipLink/ShipFactory.php) assembles a ship
from its identity, operational state and fitted components. The
[repository](../../src/Helm/ShipLink/Contracts/ShipStateRepository.php)
offers `find()` for raw lookups and `requireOperational()` for gameplay.
The latter requires a state row and a position on the map. An absent
row, missing node or failed query stops the operation. The worker can
retry a failed checkpoint without resetting the ship.

### ShipLink

The starship interface. From outside, you talk to ShipLink - the internal systems are implementation details.

-   Receives actions
-   Gathers data from systems (read-only queries and calculations)
-   Ship mutates ShipSystems directly based on system calculations
-   Collects results from each system
-   Returns aggregate ActionResult

```php
interface ShipLink {
    // Identity (from ShipPost)
    public function getId(): int;
    public function getName(): string;
    public function getOwnerId(): int;

    // Raw data access
    public function getRecord(): ShipSystems;

    // Action processing
    public function process(Action $action): ActionResult;
    public function canProcess(Action $action): bool;

    // System accessors
    public function power(): PowerSystem;
    public function propulsion(): Propulsion;
    public function sensors(): Sensors;
    public function navigation(): Navigation;
    public function shields(): Shields;
    public function hull(): Hull;
    public function cargo(): Cargo;
}
```

ShipLink has no knowledge of persistence. It operates on the data it was given.

### ActionProcessor

Orchestrates the full flow: load → build → process → save.

```php
class ActionProcessor {
    public function __construct(
        private ShipFactory $factory,
        private ShipSystemsRepository $systemsRepo,
    ) {}

    public function execute(int $shipPostId, Action $action): ActionResult
    {
        // Build (loads data internally)
        $ship = $this->factory->build($shipPostId);

        // Process (Ship mutates ShipSystems based on system calculations)
        $result = $ship->process($action);

        // Don't save if critical errors
        if ($result->hasCriticalErrors()) {
            return $result;
        }

        // Save mutated state (only dirty fields updated)
        $this->systemsRepo->save($ship->getRecord());

        return $result;
    }
}
```

## System Architecture

### Systems = Read-Only Query Objects

Systems are **read-only** - they query state and calculate values but **never mutate**.
Ship is the **single mutator** of ShipSystems.

```
┌────────────────────────────────────────┐
│ ShipSystems (Pure Data Model)          │
│ - Properties only                      │
│ - Dirty tracking                       │
│ - No domain methods                    │
└────────────────────────────────────────┘
              │
              ▼
┌────────────────────────────────────────┐
│ Systems (Read-Only)                    │
│ - Query: getCurrentPower(), isDepleted()│
│ - Calculate: calculateIntegrityAfter() │
│ - NO mutation methods                  │
└────────────────────────────────────────┘
              │
              ▼
┌────────────────────────────────────────┐
│ Ship (Single Mutator)                  │
│ - Gathers data from Systems            │
│ - Validates and decides                │
│ - Mutates ShipSystems directly         │
└────────────────────────────────────────┘
```

### System Implementation Example

Systems only read from ShipSystems and provide calculations:

```php
final class Hull implements HullContract {
    public function __construct(private ShipSystems $systems) {}

    // Read-only query
    public function getIntegrity(): float {
        return $this->systems->hullIntegrity;
    }

    public function isDestroyed(): bool {
        return $this->systems->hullIntegrity <= 0.0;
    }

    // Calculation - returns what the new value would be
    public function calculateIntegrityAfterRepair(float $amount): float {
        return min($this->systems->hullMax, $this->systems->hullIntegrity + $amount);
    }
}
```

### Ship as Orchestrator

Ship gathers from systems, validates, and mutates:

```php
final class Ship {
    private function processRepair(Action $action): ActionResult {
        $amount = $action->params['amount'];

        // System calculates the result
        $newIntegrity = $this->hullSystem->calculateIntegrityAfterRepair($amount);

        // Ship mutates directly
        $this->systems->hullIntegrity = $newIntegrity;

        return $result;
    }
}
```

### Cross-System Dependencies

Systems that need data from other systems receive the system interface:

```php
final class Propulsion implements PropulsionContract {
    public function __construct(
        private ShipSystems $systems,
        private PowerSystem $power,  // For getOutputMultiplier()
    ) {}

    public function getMaxRange(): float {
        return $this->systems->driveType->sustain()
            * $this->power->getOutputMultiplier()
            * $this->getPerformanceRatio();
    }
}
```

Since systems are read-only, there's no risk of Propulsion accidentally mutating power state.

## Actions and Results

### Action

Actions carry intent and parameters:

```php
class Action {
    public ActionType $type;
    public array $params;

    public static function jump(int $targetNodeId): self {
        return new self(ActionType::Jump, ['target_node_id' => $targetNodeId]);
    }
}
```

### ActionResult

Collects outcomes from each system involved in processing:

```php
class ActionResult {
    /** @var array<string, SystemResult|WP_Error> */
    private array $outcomes = [];

    public function add(string $system, SystemResult|WP_Error $outcome): self;
    public function hasErrors(): bool;
    public function hasCriticalErrors(): bool;
    public function get(string $system): SystemResult|WP_Error|null;
}
```

## Design Principles

### ShipSystems = Pure Data

ShipSystems contains NO domain logic. All behavior lives in System classes:

-   Easier to test systems in isolation
-   Clear separation of concerns
-   Adding a column = change model, changing behavior = change system

### Systems Own Their Domain

Each System is responsible for:

-   Reading its relevant properties from ShipSystems
-   Computing derived values (current power from timestamps, etc.)
-   Providing `calculate*` methods that return what mutations would produce
-   Providing state checks (isDestroyed, isDepleted, etc.)

Ship uses system calculations to decide what to mutate.

### ShipLink Has No Persistence Knowledge

ShipLink operates on the data it receives. It doesn't know about repositories or databases. The caller handles persistence:

-   ShipLink is testable without database
-   Factory can build ShipLink from any source
-   Persistence strategy can change without affecting ShipLink

### Dirty Tracking for Efficiency

ShipSystems extends `Database\Model` with dirty tracking:

```php
$systems->hullIntegrity = 50.0;
if ($systems->isDirty()) {
    $repo->update($systems);  // Only updates hull_integrity column
}
```

### Errors as WP_Error

Using WordPress's native error type because:

-   REST API handles it natively
-   Familiar to WP developers
-   Supports error codes, messages, and data

## Future Considerations

-   **Component damage**: Systems could have degraded states affecting performance
-   **Crew bonuses**: Crew abilities could modify system behavior
-   **AI automation**: Standing orders could trigger actions automatically
-   **Event broadcasting**: Notify other systems/players of significant events
