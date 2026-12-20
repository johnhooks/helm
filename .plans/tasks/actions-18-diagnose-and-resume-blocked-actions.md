---
status: done
area: dev
priority: p1
depends_on:
    - actions-16-separate-retries-from-game-time
---

# Diagnose and resume blocked actions

## Problem

An unreadable database row cannot enter normal action resolution. A checkpoint that
exhausts technical retries ends as failed and cannot be resumed. Operators need to
identify an unreadable record even when normal model loading fails. A failed
database write reported as an invalid action ID sends the operator looking for the
wrong problem.

## Proposed solution

Expose blocked IDs through `wp helm action blocked`. Keep the existing action
details useful for diagnosing claims, deadlines and retry holds. Preserve unreadable
rows and log the affected ID and failure. Keep healthy ships moving.

Allow `wp helm action resume <id>` to re-enable a repaired, unclaimed, blocked
checkpoint without moving its game deadline, clearing prior progress or running it
inline. Reject terminal, active and unblocked records. Distinguish an ineligible ID
from a database failure and give both commands a clear nonzero exit on operational
errors. Test concurrent resume attempts and verify exactly one subsequent award.
