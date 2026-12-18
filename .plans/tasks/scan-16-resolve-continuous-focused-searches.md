---
status: draft
area: exploration
priority: p1
depends_on:
    - scan-15-track-active-system-supply
---

# Resolve repeated discoveries during focused scans

Part of [continuous system discovery](../continuous-system-discovery.md).

## Problem

The [system scan resolver](../../src/Helm/ShipLink/Actions/SystemScan/Resolver.php)
currently walks a finite catalog at each checkpoint. A scan can continue
drawing power after all of its possible rewards have been found.

## Proposed solution

Apply the agreed progression rules to resources and salvage. When a find
is earned, reveal an eligible shared object or create a new one. Commit
work, energy, any new object, the private observation and the action result
together. Keep quotes and previews consistent with actual checkpoints.

## Acceptance criteria

-   An uninterrupted search can find multiple deposits or wrecks. An empty checkpoint spends the correct energy without allocating an object or advancing its identity.
-   Show that another pilot can independently discover the same partially consumed object. Skip exhausted or already known objects without charging for past depletion.
-   Stopping, depletion, late processing, switching focus and resuming on another owned ship preserve the correct work. Structural surveys still finish normally.
-   Compare the preview with the charged checkpoint. Return only actual findings and player progress. Hide undiscovered counts, thresholds and generation state.
