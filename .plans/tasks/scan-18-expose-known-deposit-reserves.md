---
status: done
area: exploration
priority: p1
---

# Expose current reserves for known deposits

Part of [continuous system discovery](../continuous-system-discovery.md).

[SCAN-19](scan-19-show-current-deposit-reserves.md) supersedes the live reserve
contract below. The original test record documents the earlier behavior.

## Problem

[SystemExploration](../../src/Helm/Discovery/Systems/SystemExploration.php)
originally returned only what a pilot observed at discovery. Another ship may have
removed some or all of the ore. A pilot deciding whether to return needs the current
amount.

## Proposed solution

Provide current reserves alongside historical discovery data in the shared
exploration read used by REST and the `helm/system-discoveries` ability. Keep the
existing private knowledge check and update the ability schema and descriptions.
Return `current_units` only on authorized reads. Keep `remaining_units` historical.

## Acceptance criteria

-   Two discoverers read 100, then 70, then zero after committed mining. Include a
    second test ship for one pilot and a read after leaving the system.
-   Compare REST and the registered ability, including the MCP result. A third pilot
    cannot learn the deposit's existence, key, quantity, generation index or miner
    identity.
-   Read known quantities in a batch. A missing record or failed query must never
    look like a confirmed zero. Reading cannot reveal new objects or alter work.
-   Preserve the original observation, discovery time and past action results. Keep
    wreck inventory historical. Update the
    [ability reference](../../docs/dev/abilities.md).

## Verification

[REST and ability tests](../../tests/Wpunit/Discovery/Systems/RestTest.php) resolved
ten mining cycles and compared four ships across three pilots. The fixture included
extra ships to check pilot-scoped reads. The tests covered remote reads, rejection
of remote mining before charging, one reserve query for multiple deposits, missing
stock and read errors. The full Slic suite passed 1,169 tests with 12,373
assertions. PHPStan and PHPCS passed.

On an isolated WordPress Origin at `5a6a54c`, two pilots discovered the same
controlled 100-unit deposit and wreck through System Scan. Both ships jumped away on
a seeded route. An extra test ship stayed behind to mine and salvage. A test clock
advanced the actual checkpoints.

Compared authenticated REST with both text and structured MCP results before
departure, after departure, after three and ten mining cycles and after salvage.
Both discoverers saw 100, 70 and zero current units from their own ships. Historical
reserves stayed at 100. The third pilot's entire response stayed unchanged with no
discoveries. Requests for any of the other ships returned REST 403 and an MCP
permission error.

Reads left observations, work, stock, cargo, ship state and scan results unchanged.
Recovery updated only the salvager's wreck status. The original module, scan results
and discovery times survived. Suppressing a reserve row omitted `current_units`.
Injecting a query failure returned `helm.system.exploration_read_failed` through
both transports without SQL details.
[SCAN-19](scan-19-show-current-deposit-reserves.md) covers refreshing an open Bridge
view.
