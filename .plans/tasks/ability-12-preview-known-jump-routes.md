---
status: done
area: navigation
priority: p2
---

# Preview an explicit jump route

## Problem

A shortest known path can still strand a ship. A pilot needs a cost estimate for the
specific legs they intend to submit.

## Proposed solution

Add `helm/preview-jump` for the same ship, origin, target and ordered edge IDs as
`helm/jump`. Keep `helm/plan-route` responsible for connectivity. Share the estimate
with [NAV-25](nav-25-add-jump-route-preview.md). Use the existing jump calculations
and player-owned edges, accounting for recharge between legs and core wear. Keep
final validation in submission.

## Acceptance criteria

-   A direct route and a multi-leg route agree with actual durations, power in MJ
    and core costs at fixed starting conditions. Identify the first infeasible leg.
-   Handle a reversed edge correctly. Reject discontinuous routes, inaccessible
    edges, a stale origin and a foreign ship without leaking private locations.
-   A preview cannot move the ship, claim an action or change component life or
    power. Recheck state at jump time.
-   Check the existing planner against
    [NAV-29](nav-29-add-player-route-planning-abilities.md). Record any remaining
    planner gaps separately.
-   Meet the
    [registration and verification requirements](../player-abilities.md#registration-and-verification).

## Verification

Slic passed 72 focused tests including fixed-time departure charge, recharge,
arrival wear, stale origins, privacy and shortfalls. PHPStan passed. Authenticated
REST and MCP agreed on a two-leg 13,210-second route costing 18.35 MJ and four life.
Starting with 9 MJ, both actual legs completed at their isolated deadlines. Flew the
reverse and each direction of a direct jump. The second pilot could neither preview
a foreign ship nor use its edges. PlanRoute and KnownPath tests cover NAV-29
including shortcut comparisons, ties, cycles and limits. No missing required planner
behavior found. NAV-25 retains the Bridge card.
