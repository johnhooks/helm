---
status: draft
area: navigation
priority: p1
---

# Explain how to pass a planned route into a jump

## Problem

Kestrel charted a direct connection to Proxima and spent the next turn at Sol.
Preview calls omitted the target, origin and route in succession. A subsequent
preview returned `helm.navigation.no_route` before the pilot successfully flew the
route. The rejected array's contents were not recorded.

[Plan route](../../src/Helm/Abilities/Player/PlanRoute.php) returns both `node_ids`
and `route`. The [shared jump input](../../src/Helm/Abilities/Support/Schemas.php)
accepts an array of integers without explaining which list belongs there. In a
longer flight three pilots also chose nearby Toliman before they had a known path.
The harness caught those choices before submission.

## Proposed solution

Make the handoff from `helm-plan-route` to `helm-preview-jump` and `helm-jump`
explicit in the tools. Show where to get the current node, target and ordered edge
IDs. Explain why a nearby scan target can be unreachable. Keep the pilot's chosen
path and require a separate decision to depart.

## Acceptance criteria

-   Using only MCP, preview and fly a direct route and a multi-leg route with
    different node and edge IDs. The preview must leave the ship idle.
-   Check an unreachable target and a stale starting position. The pilot can tell
    when to scan or replan without learning about undiscovered edges.
