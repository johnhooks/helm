---
status: done
area: simulation
priority: p2
depends_on:
    - shiplog-03-select-one-story-per-visit
---

# Narrate discoveries from public facts

## Problem

Repeated entries can sound interchangeable. A vivid sentence can also
invent events or give away a profitable route.

## Proposed solution

Use [VisitFacts](../../src/Helm/ShipLog/VisitFacts.php) as the factual
input to the [narrator](../../src/Helm/ShipLog/Contracts/Narrator.php).
Allow counts of attempts, missed sweeps, power interruptions and waypoints,
plus confirmed firsts, findings and recoveries. Keep ship attribution separate.

Use plain reports for ordinary outcomes. Let the selected captain react to
unusual events. Choose the subject before considering repetition.
Write shared fiction in English. Keep interface text, previews’ labels,
status summaries and errors translatable.
Save the pilot’s choice at departure. See the [offline review](../../docs/dev/ship-logs.md).

## Acceptance criteria

-   Always mention the first recorded arrival in the body, including RSS.
    Verify this with a competing discovery and every arrival line in recent history.
-   Replay an entry with the same facts, variation and recent entries. Check stable wording
    and consistent voice across a ship’s visits.
-   Compare a first attempt with two power interruptions followed by success.
    Only the latter mentions the interruptions.
-   Check that no identifiers, targets, coordinates, cargo or precise ship
    readings reach the narrator.
