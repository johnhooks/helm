---
status: draft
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

## Proposed solution

Run the [milestone flight](../continuous-system-discovery.md#the-flight-to-prove)
on a clean Origin and in the simulator. Use controlled historical supply
for the day 100 case and repeat a smaller version through ordinary scans
and recovery. Document the results in the milestone.

## Acceptance criteria

-   Demonstrate 45 depleted deposits out of 50, an all-depleted system, a first-time pilot, a returning pilot and a third pilot with no knowledge. Repeat for stripped and partly salvaged wrecks.
-   Verify private results and dated ore readings through the Bridge, REST and authenticated MCP calls. Include another system, account changes and two open sessions. Check the public catalog and logs for unintended disclosure.
-   Exercise simultaneous finds, manual stop, no automatic restart after power loss, returning to the system, full depletion, repeat recovery and rollback. Confirm the structural survey still completes and depleted stock never returns.
-   Run the relevant WordPress, simulation, browser and static checks and build using [helm-test](../../.agents/skills/helm-test/SKILL.md). Record fixture limits and outstanding risks before closing SCAN-10.
