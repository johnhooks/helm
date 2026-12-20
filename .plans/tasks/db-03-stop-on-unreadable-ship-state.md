---
status: done
area: dev
priority: p1
---

# Stop ship operations when state cannot be read

## Problem

During [DB-01](../database-failure-survey.md), a failed state query made
`WpdbShipStateRepository::findOrCreate()` attempt a duplicate insert and
return default state. The Bridge showed Sol and an idle ship. At the next
checkpoint the worker failed a valid scan with `helm.ship.no_position`
and cleared the slot. A healthy control completed one cycle.

## Proposed solution

Throw on failed reads before applying absence rules. Check the insert
result before returning defaults. Keep initialization for genuinely new
ships. Check the existing-state and creation callers for safe REST and
ability errors. Preserve the exception for the worker's technical retry.

Fail only the state SELECT for an active ship away from Sol. Verify the
deadline, position, charge, slot and progress survive. Check for erroneous
broadcasts. Retry after recovery and compare with the control. Also cover
a failed initial insert and a genuinely absent row.

## Resolution

A failed state read now stops initialization. An unsuccessful insert
also throws. REST and ability callers return a safe error. Under an
injected read failure, the worker preserved the ship, deadline and scan
progress. The next attempt completed one cycle.

Only creation writes initial state. Resolve the published Sol slug and
its system node before creating the ship. A missing state, unset position
or deleted node stops gameplay without changing the ship. Registration
is tracked in [SHIP-03](ship-03-create-ship-on-user-registration.md).
