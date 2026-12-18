---
status: done
area: rest
priority: p1
depends_on:
    - nav-49-verify-fresh-navigation-state
---

# Scope node reads to pilots

## Problem

[NodesController](../../src/Helm/Rest/NodesController.php) checks login
and reads global node rows. A subscriber can enumerate every waypoint,
read coordinates directly or infer hidden locations from totals.

## Proposed solution

Use the common visibility rule for the authenticated pilot before
filtering, counting and paging. Cover `/nodes`, `type`, `include`,
`/nodes/{id}`, `/nodes/{id}/stars`, embeds and links. Expose a paged
way to synchronize all of a pilot’s hidden discoveries, even those
without a route. Document how clients check freshness independently
of edge counts. Keep anonymous access rules unchanged.

## Acceptance criteria

-   Hidden and missing IDs produce indistinguishable single and related
    responses. Mixed bulk requests omit both kinds of unavailable ID.
-   GET and HEAD totals, pages and freshness describe only visible rows.
    Verify with two subscribers, shared caches and a conflicting user ID.
-   A new node discovery with zero new edges appears on the next refresh.
    Repeated reads grant nothing.
-   Preserve public systems, companion embeds and the compact catalog.
    No private rows enter public assets or shared response caches.
-   Replace the unrestricted waypoint expectation in the
    [controller tests](../../tests/Wpunit/Rest/NodesControllerTest.php)
    with positive and negative access cases.

## Verification

Passed 197 REST and catalog tests (1,440 assertions), PHPStan, PHPCS and the staged file checks. Reviewed REST callers and browser fetches. Hidden rows require a full private GET to detect same-count changes. Tested subscriber isolation, links, HEAD totals, catalog export and anonymous ship counts.
