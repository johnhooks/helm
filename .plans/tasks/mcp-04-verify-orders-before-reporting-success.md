---
status: draft
area: testing
priority: p2
---

# Verify accepted orders in pilot reports

## Problem

Meridian reported starting a system scan and also reported that the call was
rejected. The ship was idle and its only order was a completed survey. A debrief
based on the pilot's intention would count a search that never ran.

## Proposed solution

Make the [playtest protocol](../../.agents/skills/helm-playtest/SKILL.md)
distinguish a decision, an attempted call, an accepted order and its eventual
outcome. Preserve the pilot's reason when the observed outcome differs. Reconcile
against player-visible action history. A preview or simulation can inform a decision
without creating an order.

## Acceptance criteria

-   A rejected call followed by an idle ship and unchanged history produces zero
    accepted orders. An order that finishes between reads still counts once.
-   With a missing response, check history before acting again. Record any remaining
    uncertainty and never repeat a write to find out if it succeeded.
-   Check round totals against accepted action IDs per pilot. Keep immediate changes
    such as refits separate from queued orders.
