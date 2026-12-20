---
status: done
area: dev
priority: p2
---

# Distinguish navigation failures from missing nodes and edges

## Problem

[DB-01](../database-failure-survey.md) reproduced a valid target being
rejected by `helm/plan-route` when the node SELECT failed. A failed
edge lookup returned null for a known pair. A failed edge insert
continued until the typed return from `WpdbEdgeRepository::save()`
raised a TypeError, losing the original database cause.

## Proposed solution

Guard global node and edge reads before mapping absence. Check writes
before consuming insert IDs or reading rows back. Include relevant
IDs and the cause. Preserve successful unchanged updates, private route
visibility and the normal unreachable result.

Test failed operations against genuine missing nodes, absent edges and
unchanged rows. Check the planner's safe error and worker rollback with
no partial waypoint, traversal or pilot knowledge credited.

## Resolution

Node and edge repositories now check reads and writes before using
results. Tests distinguished absent and unreachable targets from query
failures and accepted an unchanged edge. A forced edge insert failure
rolled back the new waypoint and pilot knowledge. Retrying resolved the
scan once.
