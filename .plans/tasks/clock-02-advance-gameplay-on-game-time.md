---
status: done
area: simulation
priority: p2
depends_on:
    - clock-01-separate-queue-clock-domains
---

# Advance gameplay on game time

## Problem

Ship systems derive charge from time remaining. Changing only when a scan resolves
would change whether the same ship can sustain that scan.

## Proposed solution

Use GameClock consistently for action creation, validation, previews, checkpoints,
cancellation and results. Cover route scans, surveys, system scans, jumps, mining,
salvage, power and shield recovery. Keep deadlines in game seconds and record late
discoveries and arrivals at the logical checkpoint. Check action timestamps used by
Timeline and visit history.

Classify each timestamp used by both gameplay and infrastructure. Keep WordPress
comment dates, public log publication delays, queue maintenance, cache expiry and
telemetry on real time. Compare deterministic runs at 1× and 60× through recharge, a
power failure, a retry and a multi-leg jump. Check costs, work, core wear and cargo
at matching game instants.

## Verification

436 focused tests passed after the gameplay changes. Equal elapsed game time at 1×
and 60× produced both finds at the same checkpoint, equal work and power spend, full
shield and power recovery, and ten ore for 2 MJ. Pruning followed real time. PHPStan
and PHPCS passed.
