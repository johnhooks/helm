---
status: draft
area: ui
priority: p2
---

# Make scan drafts easy to review from the map

## Problem

The original report concerned a collapsed sidebar. The Bridge now shows a
[Review link](../../resources/packages/bridge/src/components/flight-link.tsx) to the
Timeline. A pilot who selects a scan needs to see that an order is waiting for
confirmation when the menu closes.

## Proposed solution

Check System Survey and System Scan from the star menu and the local records dialog.
Make the pending draft and the route to its controls clear on both wide and narrow
screens. Keep the existing Review link if it already meets those needs.

## Acceptance criteria

-   With an idle ship, choose each action before the system is charted. After
    charting, only System Scan remains available.
-   Verify Review opens the correct Timeline draft with its forecast, Confirm and
    Cancel. Check keyboard access after the menu closes.
-   Cancel leaves the ship idle and spends no power. Confirm starts the selected
    action once.
