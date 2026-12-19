---
status: draft
area: dev
priority: p2
---

# Compare installed components and spares

## Problem

Equipped product IDs alone cannot identify a particular spare, show
compatibility or indicate what a replacement would change.

## Proposed solution

Add `helm/inspect-loadout` over [Refit::read](../../src/Helm/ShipLink/Refit.php).
Return the current revision, slots, installed items and compatible spares
aboard. Expose the comparison data used by the Bridge, including relevant
stat changes. Keep inventory IDs distinct from blueprint IDs.

## Acceptance criteria

-   Two copies of a product remain individually identifiable. The list excludes incompatible, installed and foreign items as replacement choices.
-   A pilot can inspect and compare during an action. An empty selection of spares is a valid result.
-   Comparing a spare agrees with the Bridge and changes no charge, equipment, cargo or revision.
-   Meet the [registration and verification requirements](../player-abilities.md#registration-and-verification).
