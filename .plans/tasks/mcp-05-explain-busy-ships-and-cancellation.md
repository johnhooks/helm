---
status: draft
area: exploration
priority: p2
---

# Explain how to stop scanning before recovery

## Problem

During the 250-round flight, Meridian and Caldera made three mining attempts while a
continuous search still occupied the ship. Both initially decided to wait for it to
finish. Finding a deposit leaves the search running. Three cancellation attempts
also coincided with worker updates. Both situations returned
`helm.action.in_progress` with different messages.

The [scan description](../../src/Helm/Abilities/Player/ExploreSystem.php) already
mentions cancellation. The long flight used condensed observations, so check which
cues survive a direct MCP read before changing the API.

## Proposed solution

Make the next safe choice clear when a pilot finds something worth recovering. Show
whether the ship is surveying or searching continuously, how to identify the active
order and what stopping preserves. Distinguish a busy ship from a worker temporarily
processing the requested cancellation.

## Acceptance criteria

-   A pilot can identify an active search after a find, stop it deliberately,
    confirm the ship is idle and request mining or salvage on a later turn.
-   After a contested cancellation the pilot can recheck that action before deciding
    whether to try again. No automatic cancellation or replacement order occurs.
    Preserve the existing action-specific cancellation rules.
