---
status: done
area: navigation
priority: p2
---

# Search visible stars by name or ID

## Problem

The nearby scan list cannot locate a distant destination by name, and a catalog ID
is different from the node ID used to plan a route.

## Proposed solution

Add `helm/search-stars` with a bounded query by name or catalog ID. Search public
stars and the pilot's visible hidden systems. Return the node ID, display name and
catalog reference for disambiguation. Keep proximity, reachability and route
discovery separate.

## Acceptance criteria

-   A star outside the nearby list resolves by either name or catalog ID. Ambiguous
    names return stable, bounded results with distinct IDs.
-   An exact ID, partial name and result count cannot reveal an undiscovered system.
    A missing match returns an empty list.
-   Lookups create no discoveries and the returned node ID works with the existing
    route planner.
-   Meet the
    [registration and verification requirements](../player-abilities.md#registration-and-verification).

## Verification

14 focused WordPress tests passed with 199 assertions. PHPStan and PHPCS passed.
Found Vega outside the nearby list by name and catalog ID over authenticated MCP and
REST. The route planner accepted its destination. A second pilot could not infer a
hidden star from its exact ID, name, partial name or result limit.
