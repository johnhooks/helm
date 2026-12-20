---
status: done
area: navigation
priority: p1
depends_on:
    - nav-47-store-node-discoveries-per-pilot
---

# Record endpoints with edge discoveries

## Problem

A route scan can find a waypoint hours before it reaches the destination. Recording
node knowledge only on completion would leave a pilot with an edge whose endpoint
they cannot read after an interruption.

## Proposed solution

Grant the ship owner both hidden endpoints of each learned edge in the same
transaction as the
[scan checkpoint](../../src/Helm/ShipLink/Actions/ScanRoute/Resolver.php). Cover
every supported way of granting an edge, including simulations and demo data. Keep
world generation independent of granting knowledge. Preserve the current per-pilot
meaning of a newly charted connection.

## Acceptance criteria

-   A partial scan reveals only the completed leg and its endpoints. Power loss,
    manual stop and later action cleanup preserve committed discoveries.
-   Two pilots scanning the same leg reuse the same waypoint and edge. Repeating a
    scan creates no duplicate records or false discovery events.
-   A known waypoint can still lead to a new edge. A node grant alone never adds a
    connection.
-   Force a write failure. Roll back knowledge, action progress and associated event
    records together. Verify the retry and simulation.

## Verification

Passed 298 focused WordPress and simulation tests (3,045 assertions), PHPStan and
PHPCS. Reviewed the owner, grant and checkpoint paths. Verified SQL rollback on the
second endpoint, simulation retry without an early event, interrupted scans and two
pilots reusing the same leg.
