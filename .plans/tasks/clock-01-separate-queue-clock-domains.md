---
status: done
area: dev
priority: p2
depends_on:
    - dev-01-time-scale-constant
---

# Separate gameplay deadlines from worker timing

## Problem

[The queue](../../src/Helm/ShipLink/WpdbActionRepository.php) compares
`deferred_until`, `processing_at` and `retry_at` against one timestamp. Accelerating
all three can reclaim active work or exhaust retries early.

## Proposed solution

Compare deadlines with GameClock and lease age and retry eligibility with real UTC.
Apply the same rule to single and batch claims, model readiness, late checkpoint
processing, cancellation, diagnostics and the in-memory queue. Keep worker polling,
health checks and the
[retry schedule](actions-16-separate-retries-from-game-time.md) in real time.

Test a due action under a live lease, an expired lease, a pending retry and a late
worker catching up multiple phases at 60×. Confirm a second worker cannot repeat a
charge or award. Preserve bounded queue processing.

## Verification

217 queue, simulation and action tests passed. Five overdue jump legs resolved once
at 1× and 60×. A 300-second deadline became eligible after five real seconds while
live leases and the 60-second retry remained protected. PHPStan and PHPCS passed.
