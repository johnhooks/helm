---
status: ready
area: testing
priority: p1
depends_on:
    - actions-24-connect-playtests-to-ship-diagnostics
---

# Verify ship diagnostic isolation and overhead

## Problem

A diagnostic failure, extra query or change to timing could distort the game we are
trying to measure.

## Proposed solution

Compare equivalent scheduled scenarios at 1× and 600×, with diagnostics off and on.
Verify query parity, private data boundaries, retries, catch-up, buffered output,
projection and sink failure isolation, no duplicate charges or awards, and detached
simulation. Measure log volume and execution cost and record limitations. Run final
checks and confirm integration on the delivered revision.

Follow the [ship action diagnostics milestone](../ship-action-diagnostics.md) and
the [design proposal](../../docs/ideas/ship-action-diagnostics.md).
