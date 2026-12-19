---
status: draft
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
