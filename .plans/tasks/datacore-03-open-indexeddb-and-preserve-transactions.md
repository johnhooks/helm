---
status: done
area: navigation
priority: p1
depends_on:
    - datacore-02-capture-storage-contract-and-baseline
---

# Prove native IndexedDB transactions and connection handling

## Problem

The dedicated worker holds the disk lease until it closes. Multiple tabs
need independent connections. Every navigation refresh needs one atomic
write across the affected stores.

## Proposed solution

Open a versioned database per WordPress site and Origin with
`indexedDB.open`. Keep its identity stable during REST fallback. Define
stores and indexes in `onupgradeneeded`. Close stale connections on
`versionchange`. Report blocked upgrades, denied access and unexpected
closure through Helm diagnostics with the operation and cause.

Keep small typed helpers for `IDBRequest` results and `IDBTransaction`
completion. Share a transaction across participating repository calls
without admitting unrelated work. Abort on callback failure and resolve
writes only after `complete`. A successful request can still roll back.
Keep network calls, timers and lock acquisition outside the transaction.

Pass repositories into `datacore.transaction(async (tx) => ...)`. The
callback can read its own writes. It cannot start another transaction
through `tx`. All production callers use one atomic write per update.

## Validation

-   Open twice, close either connection, reopen and read committed records.
    Test a version upgrade with an older tab and a denied database open.
-   Verify return values, read-your-writes, full rollback and rejection
    of writes using expired transaction repositories.
-   Overlap unrelated calls and check that one caller's abort cannot
    discard the other's work. Exercise a request that succeeds before a
    later abort. Verify that the caller sees the failure.
-   Fail a bulk write midway and interrupt a writer before commit. Other readers
    must see the last complete state. Surface storage failures without
    claiming that a partial write succeeded.

## Verification

Chromium verified atomic writes across stores, including rollback after
a duplicate insert. The [transaction cases](../../tests-e2e/datacore.spec.ts)
also check that scoped repositories expire after commit.
See the [milestone results](../datacore-indexeddb.md#verification-results).
