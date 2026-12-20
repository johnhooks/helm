---
status: done
area: dev
priority: p2
depends_on:
    - ability-06-inspect-ship-cargo-hold
    - ability-07-inspect-loadout-and-spares
---

# Swap components from the hold

## Problem

Pilots need to install a specific spare without accidentally applying an outdated
comparison or moving another pilot's inventory.

## Proposed solution

Add `helm/swap-component` using ship ID, slot, inventory item ID and the inspected
revision. Delegate to [Refit::swap](../../src/Helm/ShipLink/Refit.php). Return the
updated loadout. On a revision conflict, tell the caller to inspect again before
choosing a replacement.

## Acceptance criteria

-   An idle ship installs a compatible owned spare and returns the displaced item
    once. Cargo, charge, revision and Bridge updates match a normal refit.
-   Busy ships, foreign or absent items, incompatible slots and stale revisions
    cause no inventory changes.
-   Two submissions with the same revision cannot both succeed. Never retry a stale
    choice automatically.
-   Meet the
    [registration and verification requirements](../player-abilities.md#registration-and-verification).

## Verification

17 focused WordPress tests passed with 240 assertions. PHPStan and PHPCS passed. Two
concurrent authenticated MCP calls with one revision produced one swap and one
conflict. Checked busy, wrong slot, wrong owner, stale revision, inventory and
charge. An open Bridge loadout updated from 24 to 19.44 LY per day and back after
MCP swaps without a page reload.
