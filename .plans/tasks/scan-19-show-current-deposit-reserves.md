---
status: done
area: ui
priority: p1
depends_on:
    - scan-18-expose-known-deposit-reserves
---

# Show saved discovery readings in the Bridge

Part of [continuous system discovery](../continuous-system-discovery.md).

## Problem

A live reserve read reveals other pilots' mining. Restricting live reads
to the local ship would make a reading jump back to an older value on
departure. Pilots need to know what they last observed and when.

## Solution

Use one private record per pilot and target. Discovery establishes the
first reading. Mining and salvage update the acting pilot's record at
the checkpoint deadline. Local and remote views show the same dated reading.
Keep the initial size, quantity at discovery and original scan intact.
This replaces the [SCAN-18](scan-18-expose-known-deposit-reserves.md)
live reserve response. [Rechecking known sites](scan-26-recheck-known-system-discoveries.md)
is a separate proposal.

## Acceptance criteria

-   Show saved readings locally and remotely through the Bridge, REST
    and MCP. Reopening and returning to a tab reload private records.
    No periodic stock reads. Keep unknown, exhausted and unavailable
    states distinct and disable remote recovery.
-   Preserve the combined scan's rates, work, power, stop control and
    expandable findings. Mining checks shared stock before charging.
    A stale rejected draft must show the error and prevent resubmission.
-   Keep late replies from replacing another ship's or system's view.
    Verify another pilot mining while records remain open.

## Verification

-   A clean disposable Origin used three pilots, a controlled 100-unit
    deposit, one wreck and accelerated action deadlines. Two pilots
    discovered both targets and jumped away. The fixture gave the first
    pilot an extra ship to mine and salvage while testing remote reads.
    Authenticated REST and MCP returned 100, 70 and zero for both of
    that pilot’s ships. The other discoverer
    retained 100 and the earlier wreck status. The third saw no targets.
    Reads left the database snapshots and original scan results unchanged.
-   Chromium used two pilot sessions. After mining, the miner's open
    records showed 70 on tab return and zero on reopening. The observer
    still saw 100. Confirming the stale draft showed the exhaustion error
    and disabled Confirm. A remote view disabled recovery. Switching login
    cookies and reloading while holding a previous response kept the new
    account's observations. Hook tests also cover late ship and node replies.
-   [Mining stories](../../resources/packages/bridge/src/stories/ship-actions/mining.stories.tsx)
    include saved readings. Chromium verified the available and exhausted
    controls. The PHP suite passed 1,170 tests and Vitest passed 1,401.
    PHPStan, PHPCS, TypeScript, JavaScript lint and the build passed.
    Webpack reported bundle size warnings. These fixtures verify behavior,
    not balance or sustained multiplayer load.
