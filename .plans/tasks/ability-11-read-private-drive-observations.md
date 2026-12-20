---
status: done
area: navigation
priority: p2
---

# Read private drive observations

Retired by [DB-05](db-05-preserve-drive-observations-on-failure.md). The results
below describe the original prototype.

## Problem

A pilot using MCP cannot review the drive activity already recorded for the ship in
the Bridge.

## Proposed solution

Add `helm/list-observations` for an owned ship. Use the same bounded DriveWatch
history as the ship endpoint. Preserve its local node, observation time, ordering
and retention rules.

## Acceptance criteria

-   An empty history and a recorded event match the Bridge. Repeated reads do not
    create fresh detections or consume observations.
-   Only the observing pilot can read that history. Output omits the other pilot's
    identity, route, destination and private action details.
-   The ability introduces no new detection mechanics or live ship tracking.
-   Meet the
    [registration and verification requirements](../player-abilities.md#registration-and-verification).

## Verification

32 focused WordPress tests passed with 254 assertions. PHPStan and PHPCS passed.
Starting with empty history, injected a controlled DriveWatch sample. Repeated MCP
and Abilities REST reads matched the Bridge endpoint and contained only the local
node and time. The other pilot could not read the ship.
