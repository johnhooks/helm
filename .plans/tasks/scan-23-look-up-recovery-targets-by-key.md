---
status: draft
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
