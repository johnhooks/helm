---
status: ready
area: simulation
priority: p2
depends_on:
    - scan-16-resolve-continuous-focused-searches
---

# Balance continued searches across systems

Part of [continuous system discovery](../continuous-system-discovery.md).

## Problem

Unlimited opportunities could flood the economy with ore and equipment.
Rising power costs could also make a mature pilot less capable of searching
than a new account with the same equipment.

## Proposed solution

Extend the [repeatable playtests](../../tests/_data/scenarios/system-scan-playtests/README.md).
Measure both searches together. Compare time to first wreck and wrecks per
charge for ACU against VRS and DSC. Treat the single-seed results as a baseline.
Compare fresh, mature and depleted systems with sparse and rich profiles.
Use the results to choose initial parameters for search effort, power
draw, supply and the chance of finding an existing object.

## Acceptance criteria

-   Run the matrix, repeat-focus and contention cases across multiple seeds and pilots, with one ship per pilot. Include all three sensors, all power modes and repeated charges.
-   Report time and energy to first and later finds, unsuccessful search time, active supply, material and components introduced and recovered per pilot-hour.
-   Show that other pilots can compete for discoveries and that a growing population does not guarantee a fresh reward per account. Compare searching deeper with travelling elsewhere.
-   Record the chosen values, evidence, limitations and unresolved balance questions. Keep structural surveys and route scans covered by regression tests.

## Starting point

The [combined scan baseline](../continuous-system-discovery.md#combined-scan-verification)
covers the three sensors and power modes in one seeded Sol. The contention
case grants the second pilot knowledge. Start with independent discoveries
across multiple seeds before drawing conclusions about population effects.
