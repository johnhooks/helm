---
status: draft
area: exploration
priority: p2
---

# Limit survey reads to structural keys

Follow-up to [continuous system discovery](../continuous-system-discovery.md#discovery-read-costs).

## Problem

A structural [checkpoint](../../src/Helm/ShipLink/Actions/SystemScan/Resolver.php)
loads and locks every observation to identify new bodies, then does it
again to compute coverage. [Preview](../../src/Helm/ShipLink/Actions/SystemScan/Preview.php)
and [submission](../../src/Helm/ShipLink/Actions/SystemScan/Handler.php)
also read unrelated observations for coverage. A request for
[system records](../../src/Helm/Discovery/Systems/SystemExploration.php)
decodes the entire list a second time to answer whether the survey is complete.

## Proposed solution

Calculate coverage from the current planet and belt candidate keys and
the subset known to this pilot in this system. For standalone reads,
select only matching keys in one prepared batch using `player_discovery`.
Use the equivalent keyed membership test in memory. When the complete
record is already available, reuse its keys. Keep one coverage calculation
for all callers. [SCAN-12](scan-12-reuse-survey-candidates-per-checkpoint.md)
covers repeated generation of the candidate list.

Keep the system lock and atomic observation insert. Count discoveries
committed in this checkpoint and report only newly inserted bodies.
Check both [locking and snapshot behavior](../continuous-system-discovery.md#discovery-read-costs)
before choosing the transactional read. A blanket locking lookup on
missing keys can block unrelated inserts. A plain read can predate a
competing commit.

## Acceptance criteria

-   With 10,000 unrelated finds, preview, submission and resolution read
    no deposit or wreck JSON for coverage. Verify a bounded key query
    without a query per body. A full records response reads the list once.
-   Cover empty, partial and completed systems, multiple bodies earned
    together, stale candidate versions and another pilot's knowledge in
    WordPress and simulation. Empty systems still require a powered
    survey checkpoint. A completed survey cannot be charged again.
-   Use two database sessions. Test a second ship of the same pilot that
    established a snapshot before waiting on the system lock. Verify
    current coverage, no duplicate finding and the original timestamp.
    Verify unrelated first observations can overlap. Coordinate with
    [SCAN-17](scan-17-verify-concurrent-discovery-and-recovery.md).
-   Check rollback and retry. Keep survey totals, completion time, private
    records, REST and ability results consistent. Continuous System Scan
    must still advance both searches independently of survey coverage.
