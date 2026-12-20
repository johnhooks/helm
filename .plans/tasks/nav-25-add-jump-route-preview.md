---
status: draft
area: navigation
priority: p2
depends_on:
    - nav-22-wire-route-aware-jump-ui
---

# Add jump route preview

## Problem

Route-aware jump drafts are currently local-only. The astrometric UI can find a
known path and draft the action params that the backend accepts, but it cannot show
authoritative duration or core cost before the player confirms. The draft card
either has to omit those values or guess from frontend formulas that are not yet
wired to the backend formula contract.

## Current implementation

ABILITY-12 added [Jump Preview](../../src/Helm/ShipLink/Actions/Jump/Preview.php)
and the authenticated WordPress REST ability `helm/preview-jump`. Use that contract
for the Bridge draft. If a dedicated Bridge endpoint is needed, delegate to the same
service. Action submission and resolution remain authoritative.

## Requirements

-   Use the REST preview ability for route-aware jump params.
-   The preview request must use `from_node_id`, `target_node_id`, and `route`.
-   The preview endpoint must require the same ship ownership permission as action
    creation.
-   Preview must not insert an action, set `current_action_id`, update
    `deferred_until`, mutate ship state, or mutate components.
-   Preview must validate route ownership and route continuity before returning
    estimates.
-   Preview should load the user edge route once and reuse the loaded edges for
    route walking and calculations.
-   The preview response must include per-leg edge id, from node id, to node id,
    distance in light years, duration, and core cost.
-   The preview response must include total distance, total duration, total core
    cost, first leg duration, and whether current core life is enough for the
    estimated full route.
-   Action creation and resolution must remain authoritative and continue to
    validate current server state.
-   The frontend draft card should render preview duration and core cost when the
    preview is available, and keep honest placeholders while it is loading or
    unavailable.
-   Tests must cover preview permissions, invalid routes, direct route previews,
    multi-leg route previews, no action creation side effects, and draft card
    rendering with and without preview data.
