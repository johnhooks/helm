---
status: draft
area: dev
priority: p2
---

# Review the ship status command

## Problem

`wp helm ship status` labels `deferred_until` as the completion time.
For a route scan that can be the next sweep. For a jump it can be the
end of the first leg. Operators can mistake either for the end of the action.

## Proposed solution

Compare a multi-leg jump and a running scan in the Bridge and through
MCP. Follow `current_action_id` from `helm/inspect-ship` to `helm/get-action`.
Can a pilot tell when the next checkpoint occurs and whether the finish
time is known? Record any gaps in the abilities or their MCP output.

Check whether operators need anything beyond `wp helm action get`.
Recommend retiring `ship status` if it serves no distinct operational need.
