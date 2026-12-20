---
status: done
area: exploration
priority: p2
---

# Limit survey reads to structural keys

Follow-up to
[continuous system discovery](../continuous-system-discovery.md#discovery-read-costs).

## Problem

A structural [checkpoint](../../src/Helm/ShipLink/Actions/SystemScan/Resolver.php)
loads and locks every observation to identify new bodies, then does it again to
compute coverage. [Preview](../../src/Helm/ShipLink/Actions/SystemScan/Preview.php)
and [submission](../../src/Helm/ShipLink/Actions/SystemScan/Handler.php) also read
unrelated observations for coverage. A request for
[system records](../../src/Helm/Discovery/Systems/SystemExploration.php) decodes the
entire list a second time to answer whether the survey is complete.

## Proposed solution

Calculate coverage from the current planet and belt candidate keys and the subset
known to this pilot in this system. For standalone reads, select only matching keys
in one prepared batch using `player_discovery`. Use the equivalent keyed membership
test in memory. When the complete record is already available, reuse its keys. Keep
one coverage calculation for all callers.
[SCAN-12](scan-12-reuse-survey-candidates-per-checkpoint.md) covers repeated
generation of the candidate list.

Keep the system lock and atomic observation insert. Count discoveries committed in
this checkpoint and report only newly inserted bodies. Check both
[locking and snapshot behavior](../continuous-system-discovery.md#discovery-read-costs)
before choosing the transactional read. A blanket locking lookup on missing keys can
block unrelated inserts. A plain read can predate a competing commit.

## Acceptance criteria

-   With 10,000 unrelated finds, preview, submission and resolution read no deposit
    or wreck JSON for coverage. Verify a bounded key query without a query per body.
    A full records response reads the list once.
-   Cover empty, partial and completed systems, multiple bodies earned together,
    stale candidate versions and another pilot's knowledge in WordPress and
    simulation. Empty systems still require a powered survey checkpoint. A completed
    survey cannot be charged again.
-   Use a second test ship to simulate concurrent writes for one pilot. Open the
    second session’s snapshot before waiting on the system lock. Verify current
    coverage, no duplicate finding and the original timestamp. Verify unrelated
    first observations can overlap. Coordinate with
    [SCAN-17](scan-17-verify-concurrent-discovery-and-recovery.md).
-   Check rollback and retry. Keep survey totals, completion time, private records,
    REST and ability results consistent. Continuous System Scan must still advance
    both searches independently of survey coverage.

## Verification

[WordPress regressions](../../tests/Wpunit/Discovery/Systems/SystemActionsTest.php)
check the query count, candidate order, exact identity, stale snapshots, overlapping
first inserts and retry after a failed second insert or stale work update.
[API tests](../../tests/Wpunit/Discovery/Systems/RestTest.php) cover empty systems,
repeated submissions and safe read failures. The stale launch tests verify HTTP 409
through REST and abilities, no reads of candidate keys, unchanged power and work,
and a successful retry. The
[Bridge test](../../resources/packages/shell/src/ship-actions/draft-exploration-card.test.tsx)
checks that the draft refreshes once and requires a new confirmation. A Chromium
check injected a conflict into the Storybook action store. Confirm stayed disabled
during the refresh and after a completed survey. Partial coverage allowed
confirmation again. Neither case resubmitted.
[Repository tests](../../tests/Wpunit/Discovery/Systems/RepositoryContractTest.php)
compare pilot, system, case and whitespace boundaries in both adapters.

A disposable WordPress fixture added 10,000 unrelated deposit and wreck
observations. Preview, launch and the checkpoint each issued one key query. All
three query plans used a range scan on `player_discovery` with an estimate of nine
rows and `Using where; Using index`. The full response read the observation list
once. The separate live reserve join remains.

Two MariaDB 11.8.3 sessions ran the launch handler and checkpoint resolver with two
simulated ships for one pilot, a fixed nine-body catalog and the WordPress
repository. The second session opened its snapshot before waiting on the node lock.
With snapshot isolation off, the second checkpoint confirmed the first ship's
inserts without awarding them again. With snapshot isolation on, MariaDB reported a
changed work row. Repeating the checkpoint in a fresh transaction reported all nine
bodies and zero new finds. Original timestamps survived both runs.

With partial survey work and no bodies charted, the stale launch returned the same
conflict in both modes. Another pilot inserted an observation in a different system
while the rejected transaction remained open. Only disposable sessions changed
isolation settings.

The two-session check used simulated ships and an explicit transaction retry. The
regular suite exercises the queue retry by injecting the work conflict. Independent
workers and claim takeover remain in SCAN-17.

The combined SCAN-12 and SCAN-24 changes passed 1,164 WordPress tests with 12,235
assertions and 1,400 JavaScript tests. PHPStan, PHPCS, TypeScript and JavaScript
lint passed.
