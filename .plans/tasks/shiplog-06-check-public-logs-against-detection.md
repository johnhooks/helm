---
status: draft
area: testing
priority: p1
depends_on:
    - shiplog-05-publish-delayed-departure-comments
---

# Check public logs against passive detection

## Problem

A ship name and publication time can reveal a journey even when a log
omits the destination. An observer can compare the page, feed and public
map over several hours.

## Proposed solution

Replay a busy system and a sparsely visited system with known arrival
and departure times. Compare the inferences available to a signed-out
reader with the observations available to a nearby pilot under the
[passive detection rules](../../src/Helm/ShipLink/Actions/Jump/DriveWatch.php).

Record what the current delay reveals. Recommend keeping or changing the
delay or attribution, with a concrete example for each concern.

## Acceptance criteria

-   Inspect page markup, comment REST responses and RSS before and after
    publication. Check timestamps, author links, avatars and metadata.
-   Confirm private jump IDs, account details, exact transfer times, route
    geometry and hidden resources stay private.
-   Capture the evidence and remaining gameplay decision in the milestone.
    Distinguish intended ship attribution from inferred movement.
