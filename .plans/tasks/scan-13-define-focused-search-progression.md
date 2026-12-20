---
status: done
area: exploration
priority: p1
---

# Define how focused searches progress

Part of [continuous system discovery](../continuous-system-discovery.md).

## Problem

The [Sol playtest](../../tests/_data/scenarios/system-scan-playtests/README.md)
records 21 hours and 25 minutes of scanning with no possible second deposit. Even
with more finds, the current exponential draw could make a resumed search
effectively impossible.

## Proposed solution

Compare a small number of rules for earning the next discovery opportunity, choosing
an active or new find and calculating draw over repeated charges. Record the chosen
rules and example outcomes in the [scanning design](../../docs/system-scanning.md).

## Acceptance criteria

-   Walk through a fresh system, a pilot who knows every active find, a new arrival
    in a heavily mined system and a system with nothing left.
-   Specify what persists at a checkpoint, what carries past a find and how changing
    focus, stopping or losing power affects it.
-   Show a second find and a late find with feasible equipment. Include an empty
    checkpoint and a power failure. Avoid a permanent power barrier and free rerolls
    on restart.
-   Define how sensors, system richness, existing supply and elapsed effort
    influence the result. Mark provisional balance values for SCAN-20.

## Outcome

The [playtest rules](../../docs/system-scanning.md#focused-search-progression) use
retained work, bounded seeded intervals, a choice among eligible active finds and
one new find, and a provisional draw cap at 24 study hours. The
[design checks](../continuous-system-discovery.md#scan-13-design-checks) compare
energy and supply outcomes. Implementation starts with SCAN-14.
