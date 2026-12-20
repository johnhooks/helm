---
status: done
area: exploration
priority: p1
depends_on:
    - scan-13-define-focused-search-progression
---

# Generate repeatable deposits and wrecks on demand

Part of [continuous system discovery](../continuous-system-discovery.md).

## Problem

[CandidateGenerator](../../src/Helm/Discovery/Systems/Generation/CandidateGenerator.php)
always supplies the same single deposit and wreck. Extending that fixed list would
only postpone exhaustion.

## Proposed solution

Keep structural generation stable. Derive each new find from a versioned system
seed, its focus and a stable position in that focus's sequence. Use existing
resource types and recoverable equipment. Share generation rules between the
simulator and WordPress.

## Acceptance criteria

-   Reproduce a find directly at a large index without generating earlier objects.
    Vary the order of requests and verify identical results for the same inputs.
-   Show varied resource mixes, quantities and salvage across seeds. Generated
    equipment must be usable by the existing recovery flow.
-   Adding finds leaves planet and belt identities, survey totals and completion
    unchanged, including a system with no structural bodies.
-   Generating a candidate alone creates no world supply, inventory or player
    knowledge. Keep future contents and sequence positions private.

## Outcome

Both catalogs can reproduce a deposit or wreck at any positive index without
generating earlier finds. The
[generation checks](../continuous-system-discovery.md#scan-14-generation-checks)
cover recovery, privacy and survey coverage. SCAN-15 handles allocation and SCAN-16
connects the generator to scan checkpoints.
