---
status: done
area: navigation
priority: p1
---

# Store node discoveries per pilot

## Problem

The Origin stores shared node coordinates with no record of who knows
them. Deriving visibility from incident edges alone would prevent a pilot
from learning a location independently of a route.

## Proposed solution

Follow the [user edge contract](../../src/Helm/Navigation/Contracts/UserEdgeRepository.php).
Keep shared geometry in the node repository. Give each node explicit public
or hidden visibility. Classify existing visible systems as public and
waypoints as hidden. Apply the same defaults when creating new nodes.

Add `helm_user_node` to the [schema](../../src/Helm/Database/Schema.php)
with a unique user and node pair and a UTC discovery time. Provide
`UserNode`, `UserNodeRepository`, `WpdbUserNodeRepository` and
`MemoryUserNodeRepository` through the existing providers. Give player
callers a common way to read public or discovered nodes individually,
in batches and in stable pages with matching totals.

## Acceptance criteria

-   Two pilots can discover the same shared node at different times.
    A repeat preserves the original time. A failed write raises an error.
-   A public node requires no discovery row. A hidden node with no edges
    is visible only to the pilot who learned it.
-   Verify database and simulation parity, including rollback, reset and
    clean installation. Cover a hidden node independently of its type.

## Verification

Passed 144 focused WordPress and simulation tests (1,274 assertions), PHPStan and PHPCS. Review added a forced database failure to distinguish failed writes from repeat discoveries.
