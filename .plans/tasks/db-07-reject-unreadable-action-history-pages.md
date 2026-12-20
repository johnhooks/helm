---
status: done
area: dev
priority: p2
---

# Reject unreadable action history pages

## Problem

[DB-01](../database-failure-survey.md) reproduced `helm/list-actions` reporting no
actions and no next page when its history SELECT failed on a ship with an active
scan. `ActionHistory::page()` and `VisitHistory` both rely on
`findForShipPaginated()`.

## Proposed solution

Throw on a failed page query with ship and pagination context. Return a safe action
read error through the Timeline and ability. Stop visit reconstruction on failure.
Preserve valid empty pages, pagination and REST links. Test failure on the first and
a later page, then retry with the same cursor and verify the missing records are
returned.

## Resolution

The repository throws before mapping a failed query to an empty page. Timeline and
ability requests returned safe errors on both the first and subsequent pages. Visit
reconstruction stopped. Retrying with the same cursor returned the expected action.
