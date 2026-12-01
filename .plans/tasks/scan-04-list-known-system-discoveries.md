---
status: draft
area: ui
priority: p2
depends_on:
    - scan-03-add-player-system-survey-actions
---

# List known system discoveries

## Problem

Players need somewhere to read survey findings and choose a follow-up action.
A separate system map would add another visual interface before movement or
orbital positioning has a gameplay purpose.

## Proposed solution

Expose an authenticated, player-scoped collection of known discoveries for a
system. Return recorded observations and acquisition times without revealing
hidden candidates, another player's discoveries, or their current consumption
through passive reads. Enforce this boundary on the server, including direct
requests and any equivalent abilities.

Open a compact discoveries table from the system's star-map context menu. Show
what the player found, what they learned, when it was last observed, and applicable
follow-up actions. Allow starting a survey while the ship is there and reopening
previously learned information after departure. Remote viewing must not grant a
new observation or allow an action that requires physical presence.

Use the existing star map and ship action timeline. A dedicated system map is
optional future presentation, not a dependency. Add the discovery entry point to
the existing star map and use a small table before designing a new map view.

Refresh the affected player's known-discovery collection when their survey
finishes through the existing broadcast reconciliation path. Keep the public
star cache separate from private knowledge. Handle loading, empty results,
failures, and keyboard navigation in the existing LCARS style. Show follow-up
controls only for implemented actions.

Verify that another user's records cannot appear in the table and that a stale
observation is presented as historical knowledge rather than a promise of current
availability.

Part of [system discoveries](../system-discoveries.md).
