---
status: ready
area: dev
priority: p1
depends_on:
    - actions-22-trace-ship-checkpoint-timing
---

# Explain ship action calculations

## Problem

A pilot can spend hours searching, stop short of filling a hold or fail a jump. The
final status alone cannot explain the decision.

## Proposed solution

Capture actual inputs and outcomes for route scans, surveys, both search channels,
jumps, mining and salvage. Include quiet intervals, thresholds, changes to power,
wear, reservations and actual awards, refits and power mode changes. Avoid repeating
accumulated history. Keep private values out of responses. Test representative
decisions against gameplay state.

Follow the [ship action diagnostics milestone](../ship-action-diagnostics.md) and
the [design proposal](../../docs/ideas/ship-action-diagnostics.md).
