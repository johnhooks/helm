---
status: draft
area: dev
priority: p1
---

# Prevent duplicate mining awards after claim takeover

## Problem

A worker can load a mining action, lose its expired claim to another worker, then apply the old checkpoint after acquiring the ship lock. The review reproduced 20 units in cargo with only 10 recorded on the action.

## Proposed solution

Lock and reload the action inside the checkpoint transaction. Verify the original claim and expected checkpoint before awarding cargo, marking the action failed, clearing the ship slot, or releasing the claim. Cover a worker resuming after its replacement has advanced the action. Cargo, deposit depletion, and recorded quantity must agree, and the replacement must retain ownership.

Apply the ownership check in the shared action lifecycle so it also protects scans, salvage and jumps. Verify that stale failure cleanup cannot clear a newer action from the ship slot.
