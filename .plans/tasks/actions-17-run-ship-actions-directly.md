---
status: done
area: dev
priority: p1
depends_on:
    - actions-10-order-overdue-recovery-checkpoints
    - actions-16-separate-retries-from-game-time
---

# Run ship actions directly through WP-CLI

## Problem

Host cron and the recurring ship sweep each decide when to run. They can
miss one another. Scheduling individual batches also gives general Action
Scheduler runners a chance to claim ship jobs. Helm already knows which
checkpoints are due.

## Proposed solution

Make `wp helm action run` perform one bounded pass through the existing
[processor](../../src/Helm/ShipLink/ActionProcessor.php). Remove ship sweep
registration and callbacks. Leave generation and general jobs alone.
Keep `wp helm action process --limit` available for diagnostics. Both
commands should use the same claim and resolution logic.

Start with up to four sets of 50 claims per invocation and retain the
per-action catch-up limit. Use rows claimed to determine whether another
set may be needed. A blocked row, a lost claim or a deferred retry can
consume capacity without producing a completed action. Verify that a
valid 51st row is reached after 50 unreadable rows in the first set.

An idle run should exit successfully without writing jobs. Surface queue
failures to the caller. Preserve the original deadline, release claims
safely and publish only committed events. Verify that ordinary cron,
admin visits and general queue runners cannot advance ship actions.
