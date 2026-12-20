---
status: done
area: exploration
priority: p2
---

# Preserve system scan checkpoints during database contention

## Problem

First scans for different pilots in different systems can lock the same missing
index range before inserting retained work. Under MariaDB REPEATABLE READ, one
transaction can lose a deadlock with error 1213 and its action can fail permanently.

## Proposed solution

Accumulate retained work with one insert-or-increment. On a deadlock or lock wait
timeout, roll back the whole checkpoint and leave it eligible at its original due
time. Verify overlapping first inserts on separate connections and a queue retry
that records the work and power charge exactly once.

## Verification

Two MariaDB sessions under REPEATABLE READ can start retained work for different
pilots and systems concurrently. The queue tests inject errors 1213 and 1205 after
the counter update. Both preserve the due time and allow exactly one work credit and
power charge on the next sweep.
[Regression tests](../../tests/Wpunit/Discovery/Systems/SystemActionsTest.php)
