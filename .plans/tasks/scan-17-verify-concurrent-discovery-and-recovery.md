---
status: active
area: testing
priority: p1
depends_on:
    - scan-16-resolve-continuous-focused-searches
---

# Verify concurrent discoveries and recovery

Part of [continuous system discovery](../continuous-system-discovery.md).

## Problem

A scan can select a deposit just as another ship takes its final units.
A concurrent search or a retried worker can also attempt to materialize
the same find twice.

## Proposed solution

Prove the discovery and recovery rules using independent database sessions
and the existing action worker. Follow the
[database lock order](../../docs/dev/database-locking.md). Retain regression
coverage for the actual checkpoints and final inventory.

## Acceptance criteria

-   Race two first finds in one system and two ships owned by the same pilot. Verify unique world objects, one observation per pilot and object, and no lost work.
-   Race a discovery with the last extraction and with recovery of the last module. Whichever commits first determines availability. Never award an item twice.
-   Inject a failed write and retry the same checkpoint. Repeat after a claim takeover. Verify charges, work, generated identities, cargo and action results agree.
-   Document observed database behavior separately from the simulator's sequential contention scenario.

## Verification

The [worker checks](../continuous-system-discovery.md#combined-scan-verification)
covered two salvage actions competing for one module, independent inserts
in unrelated systems and rollback after an injected wreck registration
timeout. The retry recorded one discovery. These cases used seeded
targets or a forced failure.

Run independent workers against two first finds in the same system,
including two ships owned by one pilot. Race discovery against the last
extraction and the last salvage transfer. Repeat the failed checkpoint
after claim takeover and compare ownership, charges and retained work.
