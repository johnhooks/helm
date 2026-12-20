---
status: done
area: dev
priority: p1
depends_on:
    - actions-21-normalize-ship-and-action-log-context
---

# Trace ship checkpoint timing and outcomes

## Problem

A single worker pass can resolve many overdue checkpoints. A final state cannot show
their timing or distinguish a retry from a successful write.

## Proposed solution

Record per-attempt identity, original deadline, paired real and game time, speed,
lag, real execution duration, claim and retry timing, immutable before and after
state and next deadline. Cover creation, cancellation and terminal outcomes. Keep
unconfirmed, skipped and rolled-back work distinct from durable progress. Verify
delayed processing, rollback and retries.

Follow the [ship action diagnostics milestone](../ship-action-diagnostics.md) and
the [design proposal](../../docs/ideas/ship-action-diagnostics.md).

## Verification

Passed 64 WordPress tests (671 assertions) covering frozen overdue intervals, stale
claims, rollback after dispatch failure, retry, cancellation and worker behavior.
Reviewed transaction ownership and the detached simulation binding.
