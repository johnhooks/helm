---
status: draft
area: navigation
priority: p1
depends_on:
    - nav-49-preserve-existing-waypoint-knowledge
---

# Authorize player navigation targets

## Problem

Filtering node lists leaves indirect lookups. A pilot could submit a
hidden ID to a scan, inspect a target or request a route preview that
returns a straight-line distance even when no path exists.

## Proposed solution

Apply the same visibility rule before resolving player-selected targets
or returning geometry. Trace [route planning](../../src/Helm/Abilities/Player/PlanRoute.php),
[scan validation](../../src/Helm/ShipLink/Actions/ScanRoute/Validator.php),
previews, ship and system inspection, nearby targets and jump submission
through REST and WordPress abilities, including MCP. Use shared services
for equivalent checks. Preserve capability-checked world administration.

Review [navigation helpers](../../src/Helm/Navigation/NavigationService.php)
that read global edges. Player-facing route flags and paths must use the
pilot’s discoveries. Keep internal generation able to reuse existing geometry.

## Acceptance criteria

-   A hidden target and a missing target yield equivalent failures with
    no distances, coordinates, previews, queued actions or resource changes.
-   A discovered but disconnected waypoint is a valid known location.
    It provides no jump route. Reject any unknown leg in a submitted path.
-   Verify both pilots before and after independent discovery. Preserve
    public-star targeting, ownership checks and existing edge isolation.
