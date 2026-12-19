---
status: active
area: ui
priority: p1
depends_on:
    - scan-18-expose-known-deposit-reserves
---

# Show System Scan and current reserves in the Bridge

Part of [continuous system discovery](../continuous-system-discovery.md).

## Problem

[System discoveries](../../resources/packages/bridge/src/components/system-discoveries.tsx)
previously used the recorded quantity to decide whether mining is available.
Another pilot can empty the deposit without changing this pilot's action history.

## Proposed solution

Offer one scan alongside the optional survey. Use the existing ring and
stop control. Show both study rates in the draft and deposit and wreck
totals, accumulated work and a single draw in the timeline. Keep the
combined findings expandable. Show the current quantity beside the mining control using the existing
compact system records and shared readouts. Keep the first observation
available as history. Refresh a visible record with active deposits every minute and when the tab becomes visible.

## Acceptance criteria

-   Use [helm-design](../../.agents/skills/helm-design/SKILL.md) and the [mining stories](../../resources/packages/bridge/src/stories/ship-actions/mining.stories.tsx). Cover available, partly mined, exhausted, loading and unavailable states. Distinguish zero from unknown.
-   Verify local and remote reads, reopening the view and returning to a background tab. Document the expected refresh delay and test another pilot mining while the record stays open.
-   Show exhaustion and prevent a new mining order for a known empty deposit. Keep location, idle and server-side availability checks authoritative.
-   Keep a late response from replacing another pilot's or system's view. Verify the Timeline still shows what happened during the original scan.

## Verification

The [Bridge checks](../continuous-system-discovery.md#combined-scan-verification)
cover returning to a stale draft, rejection before charging, visible
refresh, unknown quantities and exhaustion. [UI-07](ui-07-open-records-from-focused-scans.md)
verified remote history with a simulated ship and records response.

Keep a remote record visible while a second pilot mines in another
session. Check the one-minute refresh, reopening, switching accounts
during a pending read and the original Timeline observation.
