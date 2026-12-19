---
status: draft
area: navigation
priority: p2
---

# List private navigation discoveries

## Problem

Edges alone omit a discovered waypoint or hidden system that has no
known connection. The edge list already has endpoints but lacks dates.

## Proposed solution

Add paginated `helm/list-known-nodes` for the signed-in pilot's discoveries
and extend `helm/list-known-edges` with the pilot's discovery time. Include
node IDs, types, visible labels and discovery dates. Retain the existing
endpoint IDs and distance so callers can join the two lists.

## Acceptance criteria

-   An isolated discovery appears without manufacturing an edge. The list does not enumerate the whole public star catalog.
-   Pilots discovering the same object at different times see their own dates. Filter records and counts before pagination.
-   A pilot lacking the discovery cannot infer hidden nodes from edges, totals or page boundaries. Existing edge consumers still work.
-   Meet the [registration and verification requirements](../player-abilities.md#registration-and-verification).
