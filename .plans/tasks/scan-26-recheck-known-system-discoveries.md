---
status: draft
area: exploration
priority: p2
depends_on:
    - scan-19-show-current-deposit-reserves
---

# Recheck known system discoveries

## Problem

[Saved readings](../../docs/system-scanning.md#private-observations-and-concurrency)
can age while other pilots mine or salvage. A returning pilot already knows
the coordinates. Rejected mining and salvage orders cost no power but
leave the old reading in place. Checking each site by attempting recovery
can leave the pilot repeatedly choosing the same spent target.

## Proposed solution

Try **Update readings** as an explicit sensor command in System records.
Quote the cost before use. Check known active sites in the ship's current
system and save the pilot's observations. Report the outcome inline, for
example **6 checked · 2 changed · 1 depleted**. The record already shows
what changed and when. Keep routine checks out of the Timeline.

Start by evaluating an immediate command like a loadout change. Reserve
a queued ship action for work that needs a meaningful duration, occupies
the ship or can be interrupted. Compare an inexpensive fixed charge with
a cost based on targets. One minute of base sensor draw is a starting
estimate for energy. Duration, power cost, busy-ship rules and limits on
repeated checks remain open.

## Acceptance criteria

-   Check only the pilot's known deposits and wrecks in the ship's system.
    Skip confirmed empty deposits and stripped wrecks. Learn about newly
    depleted sites even though shared supply no longer lists them as active.
-   Preserve original observations, scan results and search progress. Never
    reveal new targets, other pilots or their activity. Ordinary reads stay free
    and return saved observations everywhere.
-   Show the scope, cost and result in the Bridge. Make the same command
    available through a WordPress ability. Handle no eligible targets, an
    unauthorized or remote ship and insufficient power without charging.
-   Verify a cheaper check than searching, consistent timestamps, atomic
    charging and record updates under concurrent recovery and failed or
    repeated requests. Test two pilots with one ship each.
