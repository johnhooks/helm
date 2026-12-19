---
status: done
area: exploration
priority: p2
---

# Look up mining and salvage targets by discovery key

Follow-up to [continuous system discovery](../continuous-system-discovery.md#discovery-read-costs).

## Problem

[Target validation](../../src/Helm/ShipLink/Actions/SystemOperationValidator.php)
checks pilot knowledge at submission and at every mining or salvage checkpoint.
[DiscoveryService](../../src/Helm/Discovery/Systems/DiscoveryService.php)
asks for the full system record and then searches it in PHP. Even a missing
key makes WordPress decode every observation. One unrelated malformed
observation can also prevent recovery.

## Proposed solution

Give [DiscoveryRepository](../../src/Helm/Discovery/Systems/Contracts/DiscoveryRepository.php)
a single-observation read scoped to pilot, system and discovery key. Use the
existing unique `player_discovery` index and a [prepared query](https://developer.wordpress.org/reference/classes/wpdb/prepare/)
in [WordPress](../../src/Helm/Discovery/Systems/WpdbDiscoveryRepository.php).
Use the existing keyed [memory store](../../src/Helm/Simulation/Memory/MemoryDiscoveryRepository.php)
in simulation. Share decoding and timestamp handling with `known()`.

Keep strict key and kind checks in the service. Database collation can match
a differently cased key. Knowledge authorizes a target, while the locked
deposit, wreck and inventory still determine what the ship can take. Keep
the existing [lock order](../../docs/dev/database-locking.md).

## Acceptance criteria

-   Trace both submission and a due checkpoint for mining and salvage.
    With 10,000 unrelated finds, each knowledge check issues one indexed
    query. A hit decodes one observation and an absent key decodes none.
    Include the query plan and a regression that detects a full read.
-   Compare the returned observation and original discovery time with
    `known()` in both repositories. Updating wreck status preserves time.
-   Reject a different pilot, node, case, trailing space or kind. A failed
    query or invalid target record must surface as an operational error
    with diagnostic context, distinct from a pilot who lacks knowledge.
-   Run the existing depletion, contested salvage and rollback tests.
    Verify that a retry cannot duplicate a charge or cargo award.

## Verification

A disposable WordPress 7.2 database held 10,000 unrelated observations
alongside the normal recovery fixtures. A query trace captured one
knowledge read at submission and one at the first due checkpoint for
both mining and salvage. `EXPLAIN` selected `player_discovery` on each
hit. Replaying the captured queries returned one row per hit and zero
for an absent key. This measured the knowledge lookup only.

The [recovery regression](../../tests/Wpunit/Discovery/Systems/SystemActionsTest.php)
failed for both actions before the change. An unrelated malformed record
now leaves the selected target usable. Requesting the malformed record
itself reports an error. The [repository tests](../../tests/Wpunit/Discovery/Systems/RepositoryContractTest.php)
cover pilot, system, exact key, kind and original discovery time in both
adapters. [Submission tests](../../tests/Wpunit/Discovery/Systems/RestTest.php)
inject failures into both the private observation query and the locked
deposit query. The server logs the cause and returns a safe 500 through
REST and the registered ability. The MCP error omits database diagnostics.
Neither failure queues an action or charges the ship.

A second disposable run injected a failed knowledge read at the first
checkpoint. Both actions retained their original results until retry.
After 60 seconds, mining had two due cycles and took 20 of 59 units,
leaving 39. The 6 MJ spent included prepayment for the next cycle.
Salvage transferred the only module once. Each successful checkpoint
still used one indexed knowledge read.

Both repositories return an immutable [Observation](../../src/Helm/Discovery/Systems/Observation.php).
The [DTO tests](../../tests/Wpunit/Discovery/Systems/ObservationTest.php)
cover field validation, UTC timestamps at database precision and the
separate scan result and system record formats. The 10,000-observation
retry check also passed with the DTO in place.

The full WordPress suite passed 1,153 tests with 12,099 assertions.
PHPStan, PHPCS and the changed-file coding standards check passed.
