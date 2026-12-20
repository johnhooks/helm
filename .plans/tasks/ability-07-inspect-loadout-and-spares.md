---
status: done
area: dev
priority: p2
---

# Compare installed components and spares

## Problem

Equipped product IDs alone cannot identify a particular spare, show compatibility or
indicate what a replacement would change.

## Proposed solution

Add `helm/inspect-loadout` over [Refit::read](../../src/Helm/ShipLink/Refit.php).
Return the current revision, slots, installed items and compatible spares aboard.
Expose the comparison data used by the Bridge, including relevant stat changes. Keep
inventory IDs distinct from blueprint IDs.

## Acceptance criteria

-   Two copies of a product remain individually identifiable. The list excludes
    incompatible, installed and foreign items as replacement choices.
-   A pilot can inspect and compare during an action. An empty selection of spares
    is a valid result.
-   Comparing a spare agrees with the Bridge and changes no charge, equipment, cargo
    or revision.
-   Meet the
    [registration and verification requirements](../player-abilities.md#registration-and-verification).

## Verification

16 focused WordPress tests passed with 213 assertions. PHPStan and PHPCS passed.
Verified two identical spares, read-only comparisons during an action and subscriber
isolation over MCP and REST. The browser preview and ability agreed on Endurance
speed of 19.44 LY per day, 5.67 LY range, 5 MJ per hour recharge and 205 cubic
metres of capacity.
