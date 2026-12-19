---
status: draft
area: navigation
priority: p1
---

# Preview route scans with retained work

## Problem

After a power failure a pilot cannot tell what another attempt will cost
or what progress the ship kept. The local simulator is an administrator
tool and does not represent that pilot's attempt.

## Proposed solution

Add `helm/preview-route-scan` using the owned ship, a visible target and
the same optional source and intensity as submission. Reuse the
[Bridge forecast](../../src/Helm/ShipLink/Actions/ScanRoute/Preview.php).
Expose starting work from the same initialized attempt and show estimated
power, draw and cumulative chance over the forecast horizon.

## Acceptance criteria

-   A fresh attempt, a retry after power loss and a retry after manual stop agree with the actual starting work and the Bridge at a fixed time.
-   Economy, normal and fast forecasts distinguish estimated depletion from no depletion within the horizon.
-   Reject invalid sources, inaccessible targets and foreign ships. No preview spends power, saves an action, changes retained work or reveals a future roll.
-   A normal player can preview while the local simulator remains administrator-only.
-   Meet the [registration and verification requirements](../player-abilities.md#registration-and-verification).
