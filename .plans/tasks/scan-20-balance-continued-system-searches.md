---
status: done
area: simulation
priority: p2
depends_on:
    - scan-16-resolve-continuous-focused-searches
---

# Balance continued searches across systems

Part of [continuous system discovery](../continuous-system-discovery.md).

## Problem

Unlimited opportunities could flood the economy with ore and equipment. Rising power
costs could also make a mature pilot less capable of searching than a new account
with the same equipment.

## Solution

Extend the
[repeatable playtests](../../tests/_data/scenarios/system-scan-playtests/README.md).
Measure both searches together. Compare time to first wreck and wrecks per charge
for ACU against VRS and DSC. Treat the single-seed results as a baseline. Compare
fresh, mature and depleted systems with sparse and rich profiles. Use the results to
choose initial parameters for search effort, power draw, supply and the chance of
finding an existing object.

## Acceptance criteria

-   Run the matrix, repeat-focus and contention cases across multiple seeds and
    pilots, with one ship per pilot. Include all three sensors, all power modes and
    repeated charges.
-   Report time and energy to first and later finds, unsuccessful search time,
    active supply, material and components introduced and recovered per pilot-hour.
-   Show that other pilots can compete for discoveries and that a growing population
    does not guarantee a fresh reward per account. Compare searching deeper with
    travelling elsewhere.
-   Record the chosen values, evidence, limitations and unresolved balance
    questions. Keep structural surveys and route scans covered by regression tests.

## Starting point

The
[combined scan baseline](../continuous-system-discovery.md#combined-scan-verification)
covers the three sensors and power modes in one seeded Sol. The contention case
grants the second pilot knowledge. Start with independent discoveries across
multiple seeds before drawing conclusions about population effects.

## Verification

The [balance report](../../tests/_data/scenarios/system-scan-playtests/balance.md)
compares the tuning passes with the
[baseline](../../tests/_data/scenarios/system-scan-playtests/baseline.md). The
selected rates kept mineral output, power draw and shared target selection intact.
ACU found twice as many wrecks as VRS with daily check-ins. DSC led deposit
discovery. A new pilot skipped spent targets without losing work.

-   Replayed 2,430 scans across three charges and 810 ship-weeks. The reusable
    playtest reproduced the 540 fixed-interval weekly results and all 90 interrupted
    runs completed the intervening survey.
-   Stopped at the first wreck in 90 fresh systems with a fully charged ACU ship in
    normal mode. All 90 could immediately salvage a component.
-   Ran 1,080 competition groups with one ship per pilot, plus late arrivals and
    known-route jumps. Ore and component totals reconciled.
-   Replayed the five original playtests and four JSON scenarios. Extended two
    search windows so the scripted salvage attempts reach their targets.
-   Compared ten
    [core and sensor fits](../../tests/_data/scenarios/system-scan-playtests/balance.md#core-choices)
    over 900 simulated ship-weeks. The 450 overlapping trials matched on first
    target time, counts and starts. Checked sustained scan previews, active status
    and core notes in Storybook.
-   Compared forecast endurance with actual depletion including a partial last
    cycle. Checked the Timeline draft, running scan and discovery history in
    Storybook at desktop and narrow widths.
-   WordPress passed 1,175 tests with 12,481 assertions, including structural
    surveys, route scans and a new three-day sparse-system regression. Vitest passed
    1,405 tests. PHPStan and PHPCS passed.
    [SCAN-21](../continuous-system-discovery.md#day-100-flight) verified a fresh
    Origin and the sustained ACU fit.
