---
status: done
area: dev
priority: p1
---

# Expose effective ship system readings

## Problem

A pilot can inspect charge and range but cannot tell how quickly the ship will
recover or how the installed systems behave in the current power mode.

## Proposed solution

Extend `helm/inspect-ship` with the Bridge's effective recharge, shield strength and
relevant system rates. Use the same ShipLink calculations and time reference as the
current ship view. Keep item comparisons and inventory in their own reads.

## Acceptance criteria

-   Existing fields remain compatible. Document the units of each new value.
-   At a fixed time, a partially charged ship and a full ship match Bridge readings
    across power modes and equipment changes.
-   Inspecting twice does not advance a checkpoint, persist charge or expose another
    pilot's ship.
-   Meet the
    [registration and verification requirements](../player-abilities.md#registration-and-verification).

## Verification

Six focused WordPress tests passed with 40 assertions. PHPStan passed. Two local
subscribers exercised authenticated MCP and Abilities REST. Full and partial
readings matched Bridge state across all three modes. The other pilot received a
denial. Recheck fitted hardware during ABILITY-08.
