---
status: draft
area: ui
priority: p1
depends_on:
    - scan-18-expose-known-deposit-reserves
---

# Show current reserves in the Bridge

Part of [continuous system discovery](../continuous-system-discovery.md).

## Problem

[System discoveries](../../resources/packages/bridge/src/components/system-discoveries.tsx)
currently uses the recorded quantity to decide whether mining is available.
Another pilot can empty the deposit without changing this pilot's action history.

## Proposed solution

Show the current quantity beside the mining control using the existing
compact system records and shared readouts. Keep the first observation
available as history. Define a lightweight way for an open view to refresh
after another pilot mines without requiring a new scan.

## Acceptance criteria

-   Use [helm-design](../../.agents/skills/helm-design/SKILL.md) and the [mining stories](../../resources/packages/bridge/src/stories/ship-actions/mining.stories.tsx). Cover available, partly mined, exhausted, loading and unavailable states. Distinguish zero from unknown.
-   Verify local and remote reads, reopening the view and returning to a background tab. Document the expected refresh delay and test another pilot mining while the record stays open.
-   Show exhaustion and prevent a new mining order for a known empty deposit. Keep location, idle and server-side availability checks authoritative.
-   Keep a late response from replacing another pilot's or system's view. Verify the Timeline still shows what happened during the original scan.
