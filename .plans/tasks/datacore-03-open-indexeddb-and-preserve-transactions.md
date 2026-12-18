---
status: ready
area: navigation
priority: p1
depends_on:
  - datacore-02-capture-storage-contract-and-baseline
---

# Open IndexedDB and preserve Datacore transactions

## Problem

The dedicated worker holds the disk lease until it closes. Multiple tabs
need independent connections. The existing transaction callback also
supports partial rollback through nested SQLite savepoints.

## Proposed solution

Introduce a versioned Dexie database behind the Datacore interface.
Keep storage keys scoped to the correct site, Origin and pilot even when
the catalog manifest is unavailable. Define open, close, upgrade and reset
behavior for concurrent connections. Report failures through Helm errors
and telemetry with the operation and cause.

Prove the [nested rollback contract](../../tests-e2e/datacore.spec.ts)
early. Dexie aborts a parent on nested transaction failure. Preserve the
existing behavior at the repository boundary or flag a concrete blocker
before switching the runtime. Keep external requests outside transactions.

## Validation

- Open twice, close either connection, reopen and read committed records.
  Test a version upgrade with an older tab and a denied database open.
- Verify return values, read-your-writes, full rollback, nested success,
  a caught inner failure and a failed outer transaction after inner success.
- Fail a bulk write midway and close a writer before commit. Other readers
  must see the last complete state. Surface storage failures without
  claiming that a partial write succeeded.
