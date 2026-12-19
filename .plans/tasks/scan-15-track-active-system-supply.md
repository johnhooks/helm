---
status: active
area: exploration
priority: p1
depends_on:
    - scan-14-generate-repeatable-system-finds
---

# Track active supply separately from pilot knowledge

Part of [continuous system discovery](../continuous-system-discovery.md).

## Problem

A pilot's discovery count cannot identify the next available object.
Reading every depleted deposit and stripped wreck makes a new pilot's
first search depend on how long the world has been running.

## Proposed solution

Extend the [discovery contracts](../../src/Helm/Discovery/Systems/Contracts)
and their WordPress and memory implementations. Support finding active
objects unknown to a pilot and allocating a stable new identity under the
existing system lock. Preserve exhausted records for prior discoverers.

## Acceptance criteria

-   Exercise both repositories with five active deposits among 45 depleted ones, stripped wrecks, partially recovered wrecks and a pilot who knows all active objects.
-   Check a much larger depleted history. Show that a checkpoint can select eligible supply without loading the full history or replaying earlier generation. Record the query plan or equivalent evidence.
-   Keep allocation independent across systems and focuses. A rollback leaves no new supply or observation. Existing finds retain their identity and condition.
-   Verify clean schema installation and matching simulation behavior. Rebuild the local development stack for schema changes without adding migration logic.

## Verification

Both repositories support active supply and per-system allocation. The
[database checks](../continuous-system-discovery.md#combined-scan-verification)
cover a 45-of-50 depleted history, rollback and a 100,000-deposit query
that read only five active rows. Fresh Slic installations passed.

Rebuild the local Helm Stack from a clean database. Verify the same
available targets in WordPress and the simulator for partly salvaged,
stripped and already known wrecks. Record the results before closing.
