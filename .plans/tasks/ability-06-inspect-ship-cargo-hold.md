---
status: done
area: dev
priority: p2
---

# Inspect cargo and remaining capacity

## Problem

The product catalog describes what exists. A pilot deciding whether to mine or
salvage needs to know what this ship actually carries.

## Proposed solution

Add `helm/inspect-cargo` for an owned ship. Use the same hold totals and item data
as [the cargo endpoints](../../src/Helm/Rest/ShipController.php). Distinguish
resource quantities from individual component instances. Return product references,
condition where applicable and bounded results.

## Acceptance criteria

-   An empty, mixed and full hold report the same used and remaining capacity as the
    Bridge in documented units.
-   Totals cover the entire hold even when the item list spans pages. Installed
    components are excluded.
-   A recovery changes the next read exactly once. Read access works during an
    action and rejects another pilot's ship.
-   Meet the
    [registration and verification requirements](../player-abilities.md#registration-and-verification).

## Verification

67 focused WordPress tests passed with 371 assertions. PHPStan and PHPCS passed. Two
local pilots checked empty, full, mixed and paginated cargo through MCP, REST and
the Bridge endpoints. An accelerated mining checkpoint added ten copper units and
exactly one cubic metre. Busy reads worked and foreign reads failed.
