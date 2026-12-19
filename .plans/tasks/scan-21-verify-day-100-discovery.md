---
status: done
area: testing
priority: p1
depends_on:
    - scan-17-verify-concurrent-discovery-and-recovery
    - scan-19-show-current-deposit-reserves
    - scan-20-balance-continued-system-searches
---

# Verify day 100 discovery across the game

Part of [continuous system discovery](../continuous-system-discovery.md).

## Problem

A short single-pilot simulation cannot establish whether a later arrival
can find useful resources, whether each pilot retains independent readings,
or whether retries preserve the shared economy.

## Flight plan

Run the [milestone flight](../continuous-system-discovery.md#the-flight-to-prove)
on a clean Origin and in the simulator. Use controlled historical supply
for the day 100 case. Separate the five remaining deposits from the
100-unit example so Mira can discover a target she does not already know.
Repeat with an ordinary generated deposit, using its actual starting
quantity. Give each pilot one ship. Document fixture shortcuts separately
from the normal action path in the milestone.

## Acceptance criteria

-   Start with 45 of 50 deposits depleted. Include a new arrival, a
    returning pilot and a third pilot without the shared discovery.
    Check an exhausted system, a partially salvaged two-module fixture
    and a stripped wreck. Generated wrecks carry one module.
-   Compare dated records at home, away and on return with the original
    Timeline finds. Check the Bridge, REST and authenticated MCP, account
    changes, two open sessions, the public catalog and logs.
-   Verify simultaneous finds, repeat recovery, rollback and survey
    completion. Check both searches retain work after manual stops and
    power loss. Confirm no automatic restart or replenishment. Stop
    sustained scans manually.
-   Run the WordPress, simulation, browser and static checks and build
    using [helm-test](../../.agents/skills/helm-test/SKILL.md). Record
    fixture limits and outstanding risks before closing SCAN-10.

## Verification

The [flight report](../continuous-system-discovery.md#day-100-flight)
records the results and limits. The [simulation regression](../../tests/Wpunit/Simulation/SystemDiscoveryTest.php)
covers independent discovery, travel, extraction and retained readings
for both controlled and generated deposits.
