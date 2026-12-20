---
status: draft
area: exploration
priority: p1
---

# Distinguish live system scans from surveys and simulations

## Problem

Two pilots tried to search for salvage or ore and left the ship idle. Sable sent
`focus=scan` after completing a survey. In a separate flight Meridian chose
`helm-simulate-scan` and was asked for `distance_ly`. That tool simulates route
scans for local administrators. Neither request started a search.

The [live ability](../../src/Helm/Abilities/Player/ExploreSystem.php) already
describes both modes. Its name suggests a survey, which is also the default. The
[simulator](../../src/Helm/Abilities/Simulation/SimulateScan.php) appeared in the
subscriber's tool list. Listing it does not establish permission to run it.

## Proposed solution

Make the live search easy to find from a player's tool list. Show that
`helm-survey-system` with `focus=system` searches for both deposits and wrecks.
Explain that `focus=survey` maps planets and belts once and is optional. Make the
administrative simulator clearly separate from player orders. Preserve existing
callers and permission checks.

## Acceptance criteria

-   A subscriber seeking ore can start a continuous search from a fresh ship and
    after a completed survey, using the published tools without a suggested tool
    name. Check the accepted action ID and focus through MCP.
-   A pilot seeking a body survey can still request one. Invalid focus values and
    simulation attempts cannot spend live power or create an order.
