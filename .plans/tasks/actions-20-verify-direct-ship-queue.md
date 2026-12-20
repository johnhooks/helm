---
status: done
area: testing
priority: p1
depends_on:
    - actions-18-diagnose-and-resume-blocked-actions
    - actions-19-configure-direct-ship-worker
---

# Verify the direct ship queue

## Problem

Repository tests alone cannot show whether the deployed command advances
offline ships, recovers after a crash or spends too much time booting
WordPress. Transport delays can also be mistaken for slow resolution.

## Proposed solution

Exercise the real WP-CLI command against disposable data with minute cron
and supervised polling. Compare idle polls, an on-time checkpoint, a newly
due action and a backlog against the recurring sweep under the same load.
Record process startup cost, query count, work per pass, oldest overdue
checkpoint and deadline-to-commit delay.

Overlap workers and interrupt one after claiming work. Verify eventual
recovery, bounded retries, operator resume and unchanged awards, power,
ship slots and event counts. Include a malformed row followed by healthy
work and a general queue run with explicit group exclusions. Verify star
and planet jobs still run independently.

Observe the same committed events through Reverb and Heartbeat. Measure
commit-to-display delay separately and confirm progress with no client
connected. Record the versions, workloads, results and any remaining
limits in the [milestone](../ship-action-queue.md).
