---
status: done
area: dev
priority: p1
depends_on:
    - actions-09-reject-unsaved-queue-claims
    - actions-08-guard-reclaimed-mining-checkpoints
---

# Separate technical retries from game time

## Problem

[Action::releaseForRetry()](../../src/Helm/ShipLink/Models/Action.php) changes
`deferred_until`. Moving a checkpoint to avoid a database conflict also changes when
the game believes work occurred. Retrying every few seconds can keep a damaged
action in front of healthy ones.

## Proposed solution

Keep the original deadline and record the earliest retry separately in `retry_at`.
Use the existing attempt counter for consecutive technical failures at this
checkpoint. Retry after 1, 2 and 5 minutes. On the fourth failure, preserve
completed work, fail the action with a generic message and free its ship in one
transaction. Reset the counter on success. Power exhaustion remains a gameplay
outcome.

Apply the same readiness rules to single claims, batch claims and simulation.
Respect live leases, recover abandoned ones and check ownership before releasing a
claim. Preserve earlier progress, charges and timing through contention and
restarts. Use a fresh development schema without migration. Keep retry details
private to diagnostics.
