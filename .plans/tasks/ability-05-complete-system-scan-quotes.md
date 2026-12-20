---
status: done
area: exploration
priority: p1
---

# Expose retained system scan progress

## Problem

The existing discovery response quotes scan rates and endurance. A pilot also needs
to understand the search effort kept locally before restarting.

## Proposed solution

Extend `helm/system-discoveries` with the missing local readings from the
[system preview](../../src/Helm/ShipLink/Actions/SystemScan/Preview.php). Use the
same retained work, mineral and wreck search effort and power inputs. Preserve the
existing focus quotes and distinguish a completed structural survey from a
continuous System Scan.

## Acceptance criteria

-   Local readings match the Bridge before a scan and after stopping, power loss and
    restart. Verify a sustainable and a power-limited loadout.
-   A completed survey does not prevent reading discoveries. Remote reads still show
    the pilot's dated observations without implying a local scan can start there.
-   Reading never refreshes reserves, advances search progress, reveals hidden
    supply, thresholds or future outcomes, or returns another pilot's work.
-   Meet the
    [registration and verification requirements](../player-abilities.md#registration-and-verification).

## Verification

22 WordPress tests and 211 browser package tests passed along with PHPStan, PHPCS
and type checks. Local Bridge previews, Abilities REST and MCP agreed on saved
effort. Tested stop, depleted power, restart, remote reads, pilot isolation and
sustained Efficiency operation with an Endurance core. Route preview fixtures also
reflect the new work fields.
