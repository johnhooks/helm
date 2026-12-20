---
status: done
area: testing
priority: p1
depends_on:
    - actions-23-explain-ship-action-calculations
---

# Connect playtests to ship diagnostics

## Problem

Pilot decisions cannot currently be joined reliably to work performed between turns
or across local resets.

## Proposed solution

Document and exercise opt-in capture for web and worker with a shared run ID.
Correlate decisions and action IDs privately, verify both processes emit logs,
distinguish final turns from later reconciliation, and provide runnable analysis
queries. Verify on fresh local Helm Stack with authenticated pilots and record
evidence including volume and worker cadence.

Follow the [ship action diagnostics milestone](../ship-action-diagnostics.md) and
the [design proposal](../../docs/ideas/ship-action-diagnostics.md).

## Verification

Verified private run IDs in five logging tests (48 assertions) and both documented
jq queries. Two authenticated pilots on a fresh local Origin produced 101 committed
checkpoints, two fulfilled orders and no logged warnings or errors. See the operator
guide for timings and volume.
