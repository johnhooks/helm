---
status: done
area: dev
priority: p2
---

# Introduce an Origin game clock

## Problem

A full flight takes hours of real time. The original proposal divided new deadlines
by a configuration constant. That leaves running actions at their old speed, changes
rounding between cycles and gives elapsed-time readers a different answer from the
worker.

## Proposed solution

Implement the [shared game clock](../game-clock.md) with a real UTC anchor, a game
UTC anchor and a speed persisted together per Origin. Use the same clock from PHP
requests and worker processes. Leave `Date::now()` on real UTC. Treat an
unconfigured Origin as 1×. Surface a failed read of saved clock state through Helm's
existing error handling so an accelerated world cannot silently jump back to real
time.

Test a clean Origin, elapsed time offline, two independent readers and changes from
1× to 60× to 1× with no discontinuity. Reject invalid speeds without changing saved
state. Verify a detached simulation can advance independently. Keep the live speed
control for CLOCK-05.

## Verification

Origin and clock checks passed (54 tests). Two readers agreed after a minute at 60×.
Returning to 1× preserved the offset and fractional seconds. Invalid input left the
saved clock unchanged and an injected read failure returned 503.
