---
status: draft
area: dev
priority: p1
---

# Order overdue recovery checkpoints by due time

## Problem

[ActionProcessor](../../src/Helm/ShipLink/ActionProcessor.php) drains one action's overdue cycles before moving to the next action. Two miners starting together with 15 units remaining and ten-unit batches received 10 and 5 units with two one-minute sweeps. A single sweep after two minutes gave them 15 and 0. Both WordPress and the simulator reproduced this difference. The first miner's second cycle ran ahead of the second miner's first cycle.

## Proposed solution

Resolve competing recovery checkpoints in logical due-time order with a stable tie-breaker. Preserve [bounded catch-up](actions-05-evaluate-overdue-phase-catchup.md), claim ownership and a separate commit for each checkpoint.

Compare on-time and delayed processing for the same miners and for two salvagers sharing a wreck with multiple items. Verify identical awards per pilot, energy charges and remaining contents in WordPress and simulation. Include staggered starts as well as ties.
