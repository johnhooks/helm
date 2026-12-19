---
status: done
area: exploration
priority: p1
depends_on:
    - scan-15-track-active-system-supply
---

# Resolve repeated discoveries during one System Scan

Part of [continuous system discovery](../continuous-system-discovery.md).

## Problem

The [system scan resolver](../../src/Helm/ShipLink/Actions/SystemScan/Resolver.php)
previously walked a finite catalog at each checkpoint. A scan could continue
drawing power after all of its possible rewards have been found.

## Proposed solution

Offer System Survey and System Scan using the existing survey action.
Apply one interval's power cost to two independent searches. Retain both
studies, draw depth and thresholds. Only the pilot stopping or running out
of power ends normal scanning. Do not reserve power or restart automatically. When a find
is earned, reveal an eligible shared object or create a new one. Commit
work, energy, any new object, the private observation and the action result
together. Keep quotes and previews consistent with actual checkpoints.

## Acceptance criteria

-   An uninterrupted search can find multiple deposits or wrecks. An empty checkpoint spends the correct energy without allocating an object or advancing its identity.
-   Show that another pilot can independently discover the same partially consumed object. Skip exhausted or already known objects without charging for past depletion.
-   Stopping, depletion, late processing, running an intervening survey and resuming on another owned ship preserve the correct work. Structural surveys still finish normally.
-   Compare the preview with the charged checkpoint. Return only actual findings and player progress. Hide undiscovered counts, thresholds and generation state.

## Verification

The [combined checks](../continuous-system-discovery.md#combined-scan-verification)
cover simultaneous discoveries, interruption, powered fractions, independent
shared targets and fresh supply after depletion. Contention across independent
worker processes remains SCAN-17.
