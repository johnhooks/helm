---
status: draft
area: exploration
priority: p3
---

# Reuse survey candidates within each checkpoint

## Problem

The [system scan resolver](../../src/Helm/ShipLink/Actions/SystemScan/Resolver.php) generates the same system three times during a structural checkpoint. Discovery, coverage and completion each request the catalog while the system lock is held. This adds work even when the scan finds nothing.

## Proposed solution

Use one set of generated candidates per structural checkpoint. Compute coverage and completion from the pilot's knowledge including discoveries earned during that checkpoint. Verify one generation per checkpoint and unchanged results for empty, partially charted and fully charted systems.
