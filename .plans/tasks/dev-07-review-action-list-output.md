---
status: draft
area: dev
priority: p3
---

# Review the action list command

## Problem

`wp helm action list` calls `findPending()`, which excludes running actions even
when the worker can claim their next checkpoint. An empty queue prints
`No pending actions.` even with `--format=json` or `--format=ids`. Scripts cannot
reliably consume that output.

## Proposed solution

Check how operators use this command alongside `action stats`, `action get` and
`action blocked`. Decide whether it should show pending actions only, work the
worker can claim, or be retired. Compare the output for a future action, a due
running scan and an empty queue. If retained, specify valid empty output for each
format and make the command help match its scope.
