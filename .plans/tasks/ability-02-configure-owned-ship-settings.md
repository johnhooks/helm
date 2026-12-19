---
status: draft
area: dev
priority: p1
depends_on:
    - ability-01-expand-ship-system-readings
---

# Configure an owned ship

## Problem

A pilot who notices insufficient power through MCP must switch to the
Bridge to change operating mode. More ship settings may follow.

## Proposed solution

Add `helm/configure-ship` with `ship_id` and explicitly supported settings.
Start with just `power_mode` accepting `efficiency`, `normal` or `overdrive`.
Share the change operation in [ShipController::patch](../../src/Helm/Rest/ShipController.php)
through ShipLink. Keep ownership checks at both entry points. Update the
requested fields atomically and return the current ship. Add future
settings individually when their rules are known.

## Acceptance criteria

-   Empty changes, unknown fields, invalid values and foreign ships produce no writes. Omitted fields stay unchanged.
-   A real mode change preserves charge and follows the Bridge's checkpoint and ship notification rules. Repeating the same setting is safe.
-   A pending overdue checkpoint prevents switching modes until it resolves. Failed writes leave the previous state intact.
-   The Bridge observes an MCP change and a subsequent inspection reflects a Bridge change.
-   Meet the [registration and verification requirements](../player-abilities.md#registration-and-verification).
