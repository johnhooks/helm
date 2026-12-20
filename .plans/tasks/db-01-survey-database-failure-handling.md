---
status: done
area: dev
priority: p2
---

# Survey database failure handling across Helm

## Problem

A failed query can look like an empty result, a missing record or a
successful operation. [DB-02](db-02-reject-unverified-power-mode-changes.md)
shows how a single failed read can change a past checkpoint. Similar
assumptions can hide lost writes, bypass ownership checks or leave a
misleading value in a cache after the database recovers.

## Proposed solution

Inventory database access across Helm, including repositories, direct
`$wpdb` calls, transaction helpers, background jobs, CLI commands and
browser DataCore storage. Follow results through their callers to the
Bridge, REST, abilities, MCP and workers. Prioritize decisions affecting
ownership, action deadlines, progress, inventory and awards.

Use these checks for each path.

-   Database failures should throw at the persistence boundary. Preserve
    legitimate absence, empty collections, zero counts and unchanged
    writes. Check the actual return contract of each database API.
-   Check that callers distinguish optional records from required
    references. Trace rollback, worker retry, cache updates and broadcasts
    when a read or write fails.
-   Check that diagnostics retain the operation, relevant IDs and cause,
    and that player responses use [safe errors](../../docs/dev/errors.md).

## Deliverables

Record the areas reviewed, any gaps and a prioritized list of findings.
For each finding, identify the call site, trigger, observable effect and
smallest useful fix. Separate reproduced failures from suspected ones.
Use isolated fault injection for high-impact cases and compare against a
successful empty read or unchanged write where applicable.

Link existing issues and file focused follow-ups for confirmed gaps.
Keep this survey separate from the fixes and from
[database connection injection](dev-04-inject-wordpress-database-connection.md).

## Results

The [survey](../database-failure-survey.md) records the inventory,
isolated WordPress probes, controls and remaining review leads.
DB-03 through DB-08 track the six confirmed gaps. Prioritize the
state read that ended a valid scan without a worker retry.
