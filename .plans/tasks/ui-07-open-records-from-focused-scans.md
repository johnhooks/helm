---
status: done
area: ui
priority: p3
---

# Open system records from a past System Scan

## Problem

The original resource and salvage cards required the pilot to find the
star again to inspect its records.

## Outcome

The combined [scan card](../../resources/packages/shell/src/ship-actions/exploration/action-frame.tsx)
opens system records using the action's node and ID. The dialog marks
that scan's findings alongside previous discoveries.

## Verification

A focused Vitest check used the [Timeline fixture](../../resources/packages/shell/src/ship-actions/story-fixtures/action-store.tsx)
with the ship at Sol, a newer local action and a past Tau Ceti scan.
The card requested Tau Ceti records, highlighted the scan's deposit
and wreck, left an older pocket unmarked and disabled all three recovery
buttons. The check simulated the post-travel state and records response.
Live cross-session refresh remains in [SCAN-19](scan-19-show-current-deposit-reserves.md).
