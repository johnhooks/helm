---
status: draft
area: exploration
priority: p2
---

# Help pilots compare sensors for wreck searches

## Problem

In a read-only flight Sable could compare ACU and VRS accuracy and range but could
not tell which would help find wrecks. In the 250-round flight Sable visited
multiple systems and recovered no wrecks. That outcome alone does not establish a
balance problem.

[Loadout comparisons](../../src/Helm/Abilities/Support/Schemas.php) show range and
accuracy. The current system quote separately exposes search rates, endurance and
work saved at that star. The [pilot manual](../../docs/user/search-a-system.md)
explains why time spent searching elsewhere does not advance the local search.

## Proposed solution

Check what a subscriber can infer from the current equipment, product and discovery
tools. Help the pilot compare the effect of a compatible spare on wreck hunting,
mineral search and sustainable power draw. Distinguish the current ship's effective
rates from catalog values and estimates. Start with existing readings and identify
what is genuinely missing.

## Acceptance criteria

-   With an ACU and a compatible alternative, a pilot can explain the tradeoff
    before swapping, including the effect of the fitted core and power mode.
-   After finding ore, leaving and returning, a pilot can identify the saved wreck
    work for that star. Keep hidden thresholds and undiscovered wrecks private.
    Avoid promising a specific discovery time.
