---
status: draft
area: dev
priority: p1
---

# Reject unsaved queue claims

## Problem

[WpdbActionRepository::claimReady()](../../src/Helm/ShipLink/WpdbActionRepository.php) returns selected actions as claimed even if the batch update fails. Injecting a lock wait timeout (1205) on that update still produced one processed action and one completed survey cycle. Another worker could claim the same work.

## Proposed solution

Only return claims the database committed for this worker. If the claim read or write fails, or the write covers fewer rows than selected, roll back the batch and report the failure. Leave the original checkpoints eligible for retry.

Exercise the failed claim update through the WordPress queue. Verify zero work, charges, awards and broadcasts on failure, followed by exactly one checkpoint on a successful retry. This happens before the [claim takeover case](actions-08-guard-reclaimed-mining-checkpoints.md).
