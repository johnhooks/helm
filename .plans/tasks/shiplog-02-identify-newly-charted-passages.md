---
status: active
area: navigation
priority: p1
---

# Identify newly charted passages

## Problem

A successful scan can follow a connection the pilot already knows.
Conversely, a failed attempt can discover a waypoint that helps a later
attempt succeed. Looking only at the last scan misclassifies both visits.

## Proposed solution

Record whether a [scan checkpoint](../../src/Helm/ShipLink/Actions/ScanRoute/Resolver.php)
added a connection for this pilot. Preserve the original discovery time
on duplicate writes. Keep the evidence private and give the simulator
the same behavior.

Count a passage only when a scan reaches its target and an attempt to
reach that target from the same origin during this visit added a connection.
Leave older scans without evidence alone.

## Acceptance criteria

-   A repeat insert for the same pilot keeps the first discovery date.
    A second pilot can discover the same connection independently.
-   A waypoint alone stays silent. A successful retry can use its evidence.
-   Reaching a familiar target over known connections yields no story.
