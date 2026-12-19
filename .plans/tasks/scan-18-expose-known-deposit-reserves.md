---
status: active
area: exploration
priority: p1
---

# Expose current reserves for known deposits

Part of [continuous system discovery](../continuous-system-discovery.md).

## Problem

[SystemExploration](../../src/Helm/Discovery/Systems/SystemExploration.php)
originally returned only what a pilot observed at discovery. Another ship may have
removed some or all of the ore. A pilot deciding whether to return needs
the current amount.

## Proposed solution

Provide current reserves alongside historical discovery data in the
shared exploration read used by REST and the `helm/system-discoveries`
ability. Keep the existing private knowledge check and update the ability
schema and descriptions. Return `current_units` only on authorized reads.
Keep `remaining_units` historical.

## Acceptance criteria

-   Two discoverers read 100, then 70, then zero after committed mining. Include another ship owned by one pilot and a read after leaving the system.
-   Compare REST and the registered ability, including the MCP result. A third pilot cannot learn the deposit's existence, key, quantity, generation index or miner identity.
-   Read known quantities in a batch. A missing record or failed query must never look like a confirmed zero. Reading cannot reveal new objects or alter work.
-   Preserve the original observation, discovery time and past action results. Keep wreck inventory historical. Update the [ability reference](../../docs/dev/abilities.md).

## Verification

[REST and ability tests](../../tests/Wpunit/Discovery/Systems/RestTest.php)
compare two discoverers and an uninformed third pilot at 100, 70 and zero
units. The test sets reserves directly. It also covers failed reads.
[Authenticated MCP checks](../continuous-system-discovery.md#combined-scan-verification)
covered depletion and rejected orders.

Repeat with mining changing the reserve. Compare REST and authenticated
MCP for both discoverers after departure and from another owned ship.
Check the third pilot's response for leaked identities and quantities.
