---
status: draft
area: navigation
priority: p2
---

# Investigate route scan work carryover

## Problem

On Aurora’s route to Tau Ceti, running out of power made a retry feel worthwhile. A
sharp drop in discovery chance can also make it look like earlier progress vanished.
Pilots need to know whether the next attempt keeps work on the current connection or
starts a new leg.

## Proposed solution

Verify what survives each transition in a repeatable multi-leg scan. Compare the
last paid check before a power failure with the first check after a retry on the
same ship and route. Track accumulated work, sweep phase, discovery chance and known
connections separately. Check what happens after discovering a waypoint, including a
power failure on the very next check. Distinguish the stored player-stop case from
the deferred controls in [nav-33](nav-33-add-immediate-scan-stopping.md).

Compare the current rules with retaining some work into the next leg. Measure time
and energy to finish, the benefit of retrying and whether restarting becomes
preferable to continuing a sweep. Use Aurora’s Proxima Centauri to Tau Ceti route
and a short direct route for comparison.

Recommend which work should carry forward and what the timeline can accurately tell
the pilot. Document the tradeoffs with
[nav-31](nav-31-add-accumulated-route-scan-work.md). Leave gameplay, recording and
cancellation changes for a separate decision.
