---
status: done
area: navigation
priority: p1
---

# Preserve navigation failures from Origin to the map

## Problem

Three paths lose information about a navigation failure.

-   [NodesController](../../src/Helm/Rest/NodesController.php) lets a failed visible
    node count or read escape from the collection, single node and node stars
    endpoints. The client loses the structured failure.
-   [PlanRoute](../../src/Helm/Abilities/Player/PlanRoute.php) passes through
    [navigation errors](../../src/Helm/Navigation/NavigationService.php) without
    their HTTP status. WordPress returns 500 for an invalid target that maps to 422.
    The existing exception conversion only covers thrown Helm exceptions.
-   [Edge](../../resources/packages/nav/src/fetch-edges.ts) and
    [node](../../resources/packages/nav/src/fetch-nodes.ts) requests can reject with
    a raw response when reading pagination headers. Wrapping it directly leaves the
    server's code, status and safe detail unavailable to the formatter.

## Proposed solution

Follow [EdgesController](../../src/Helm/Rest/EdgesController.php) for failed node
reads. Log the operation, pilot, relevant IDs and cause. Return a safe
`NavigationNodeReadFailed` response. Preserve the mapped status and existing data on
all route planning failures. Normalize raw responses with `HelmError.asyncFrom`
before wrapping them in navigation context.

## Acceptance criteria

-   Inject a count failure and a row failure. Cover paginated and included nodes, a
    single node and its stars. Assert safe 500 responses, legitimate empty
    collections, unchanged visibility rules and 404 for an absent node.
-   Check the WordPress ability REST response for an invalid target (422), the
    search limit (400) and a failed route query (500). Preserve node IDs and limit
    metadata. A valid unreachable destination still returns a successful plan with
    `reachable: false`.
-   Exercise a rejected page, an edge lookup and a bodyless HEAD request. Preserve
    safe JSON detail when available and status on empty or invalid bodies. A failed
    refresh must leave the last complete navigation data intact.

## Verification

WordPress passed 67 tests (454 assertions), including failed counts and reads,
visibility, empty and missing nodes, and real ability requests for an unreachable
destination, invalid target, 1,000 expansions and a failed query. All 48 navigation
client tests passed, including partial pages, edge lookup, HEAD and retaining local
data. PHPStan, PHPCS error checks, ESLint and TypeScript passed.
