---
status: done
area: exploration
priority: p3
---

# Reuse survey candidates within each checkpoint

## Problem

The [system scan resolver](../../src/Helm/ShipLink/Actions/SystemScan/Resolver.php)
requests structural candidates when awarding bodies. The subsequent
[coverage calculation](../../src/Helm/Discovery/Systems/DiscoveryService.php)
requests the same candidates again while the system lock is held.

## Proposed solution

Generate the ordered list once per structural checkpoint. Reuse it for
thresholds, new findings and final coverage. Keep its lifetime local to
the checkpoint. [SCAN-24](scan-24-limit-survey-reads-to-structural-keys.md)
covers the separate cost of reading pilot knowledge.

## Acceptance criteria

-   Count catalog calls on checkpoints with and without new discoveries.
    Verify one candidate generation per structural checkpoint.
-   Preserve survey order and coverage for empty, partial and completed
    systems. Include the final body in the completing checkpoint.

## Verification

The [simulator regression](../../tests/Wpunit/Simulation/SystemDiscoveryTest.php)
counts one catalog call at launch, one for the checkpoint with no finds
and one for the completing checkpoint with multiple finds. It checks
the generated order and includes the final body in the reported total.
[SurveyCoverage](../../src/Helm/Discovery/Systems/SurveyCoverage.php)
lives for one operation. No service retains the list between checkpoints.

The [WordPress tests](../../tests/Wpunit/Discovery/Systems/SystemActionsTest.php)
also cover partial knowledge, simultaneous finds and rollback. Empty
systems require a powered checkpoint in WordPress and simulation.
