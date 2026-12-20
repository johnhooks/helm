---
status: done
area: exploration
priority: p1
depends_on:
    - scan-14-generate-repeatable-system-finds
---

# Track active supply separately from pilot knowledge

Part of [continuous system discovery](../continuous-system-discovery.md).

## Problem

A pilot's discovery count cannot identify the next available object. Reading every
depleted deposit and stripped wreck makes a new pilot's first search depend on how
long the world has been running.

## Proposed solution

Extend the [discovery contracts](../../src/Helm/Discovery/Systems/Contracts) and
their WordPress and memory implementations. Support finding active objects unknown
to a pilot and allocating a stable new identity under the existing system lock.
Preserve exhausted records for prior discoverers.

## Acceptance criteria

-   Exercise both repositories with five active deposits among 45 depleted ones,
    stripped wrecks, partially recovered wrecks and a pilot who knows all active
    objects.
-   Check a much larger depleted history. Show that a checkpoint can select eligible
    supply without loading the full history or replaying earlier generation. Record
    the query plan or equivalent evidence.
-   Keep allocation independent across systems and focuses. A rollback leaves no new
    supply or observation. Existing finds retain their identity and condition.
-   Verify clean schema installation and matching simulation behavior. Rebuild the
    local development stack for schema changes without adding migration logic.

## Verification

Rebuilt an isolated development stack from an empty database at `a7429eb` with
WordPress 7.2, PHP 8.5.13 and MariaDB 10.6.20. Schema and stack checks passed with
4,060 stars and one starter ship. No migration was needed.

WordPress and simulation offered the same five deposits out of 50 to a new pilot and
none to the pilot who knew all five. Both returned the same wreck identity with the
remaining VRS Mk I after removing its original sensor. Generated wrecks have one
module, so this fixture added a spare. After the last transfer the wreck disappeared
from new searches even before its status changed to stripped. Earlier observations
survived.

Added 99,950 depleted deposits to the WordPress fixture. Ten pilot IDs each crossed
a controlled resource threshold in `SystemSearch::advance()`. Each trial rolled back
to the same starting state. Seven selected active deposits and three generated a new
deposit. None selected spent ore. MariaDB `ANALYZE` on the captured query showed a
range scan of five actual rows on `available_deposits` and a `player_discovery`
lookup for each. These were sequential checkpoints.
[SCAN-17](scan-17-verify-concurrent-discovery-and-recovery.md) covers independent
workers.

The
[repository tests](../../tests/Wpunit/Discovery/Systems/RepositoryContractTest.php)
cover salvage availability, rollback and independent sequences in both adapters. The
full Slic suite passed 1,166 tests with 12,277 assertions. PHPStan and PHPCS passed.
