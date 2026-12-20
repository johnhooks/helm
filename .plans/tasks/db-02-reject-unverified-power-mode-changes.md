---
status: done
area: dev
priority: p1
---

# Reject power mode changes when the current action cannot be read

## Problem

[ShipConfiguration](../../src/Helm/ShipLink/ShipConfiguration.php) blocks a
mode change until an overdue checkpoint has resolved. On a cache miss,
[WpdbActionRepository::find()](../../src/Helm/ShipLink/WpdbActionRepository.php)
returns null for both a missing row and a failed query. Even with a
`current_action_id`, the ship then accepts the change and broadcasts it.

The mode change preserves the current charge by recalculating
`power_full_at`. The [scan resolver](../../src/Helm/ShipLink/Actions/ScanRoute/Resolver.php)
checks charge at the earlier deadline using the new recharge rate. That
can change the outcome of a cycle that was already due.

## Reproduction

Reproduced in isolated WordPress tests through both Bridge PATCH and
`helm/configure-ship`. Start a Normal route scan with 0.25 MJ. Leave the
five-minute checkpoint unresolved. At minute nine, evict the action from
the object cache and fail only its lookup while requesting Overdrive.
Restore the query and resolve the checkpoint.

| Action lookup | Mode change               | Charge at minute five | First cycle                      |
| ------------- | ------------------------- | --------------------- | -------------------------------- |
| Successful    | HTTP 409, stays in Normal | 1.083 MJ              | Completed                        |
| Failed        | HTTP 200, saves Overdrive | 0.882 MJ              | Failed with `resource_exhausted` |

Both ships had about 1.75 MJ at minute nine. Only the failed lookup
produced a `ship.state.updated` event for the mode change.

## Proposed solution

Throw on a database error in the repository. Preserve null for a
successful lookup with no matching row. If a ship references an action
that cannot be loaded, stop the mode change in the existing transaction.
Log the ship ID, action ID and cause. Return a safe Helm error through
both entry points. Preserve the [lock order](../../docs/dev/database-locking.md).

## Verification

-   Cover a failed query and a missing referenced row. Neither may change
    charge, mode or action ownership, or emit a ship update.
-   After recovery, resolve the original checkpoint under Normal and
    confirm the same outcome as the control.
-   Keep idle changes, same-mode requests, changes before a future
    checkpoint and the existing overdue rejection working.
-   Review other callers of `find()` for safe handling of the new exception.
    Track broader findings in [DB-01](db-01-survey-database-failure-handling.md).

## Resolution

The repository now throws on query failure. Configuration rejects
missing or mismatched references before changing charge. Both the
Bridge and ability returned a safe 500 on the injected failure and on a
missing reference. State and recorded events were unchanged. Restoring
the query restored the overdue 409. The original cycle then completed
under Normal and the next mode change succeeded.

[ConfigureShipTest](../../tests/Wpunit/Abilities/Player/ConfigureShipTest.php)
also checks the action permission and detail routes. The CLI reports
the lookup failure to the operator. A failed ship log lookup propagates
to the job runner. The queue resolves an existing claim and simulation
uses the memory repository. See the [survey](../database-failure-survey.md)
for separate state and history query findings.
