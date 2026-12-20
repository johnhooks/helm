---
status: done
area: navigation
priority: p1
depends_on:
    - nav-48-record-endpoints-with-edge-discoveries
---

# Verify fresh navigation state

## Problem

Development data predates private discoveries. Reusing it would hide missing grants
or make a valid route appear incomplete.

## Proposed solution

Start from an empty test Origin with the current schema. Use normal discovery writes
for routes and explicit grants for isolated locations. Rebuild the local development
site with the coordinated server and client in
[NAV-55](nav-55-verify-private-waypoint-discoveries.md). Keep schema version 1 and
skip legacy data migration.

## Acceptance criteria

-   Start with no private knowledge. Establish overlapping routes for two pilots and
    park a ship at an independently known waypoint.
-   Reinitialize on the same schema during a multi-leg jump. Verify discovery times,
    exact grants and arrival at each waypoint.
-   An unrelated pilot sees the public system and no private locations.

## Verification

Passed 98 focused tests (899 assertions), PHPStan and PHPCS. Review replaced table
DDL inside the fixture with normal startup and a cache flush. Both queue isolation
checks and the two-leg flight passed on a fresh Slic site.
