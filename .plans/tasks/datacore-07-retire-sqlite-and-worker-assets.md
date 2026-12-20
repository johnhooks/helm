---
status: done
area: dev
priority: p1
depends_on:
    - datacore-01-share-persistent-cache-across-tabs
---

# Retire the SQLite runtime and worker assets

## Problem

The production bundle, admin bootstrap, tests and diagnostics currently assume
SQLite, a dedicated worker and an OPFS disk lease. A partial cutover can ship stale
assets or leave the Bridge waiting for a worker.

## Proposed solution

Ship native IndexedDB as the sole Datacore backend, with no runtime storage
dependency. Remove wa-sqlite, its WASM, SQL helpers, obsolete worker protocol, lock
fallback, bootstrap settings and build entries. Update package manifests, lockfile,
Vite, Storybook, test fixtures and development guides. Keep the public map
independent. Report real IndexedDB state and actionable errors in Settings.

Treat an existing OPFS install as a cold browser cache. Keep the server data and
unrelated local files intact. Document upgrade and rollback through normal
authenticated hydration.

## Validation

-   Build from a clean dependency install, inspect the release archive and loaded
    scripts for retired assets or bundled database libraries. Verify no requests
    target the removed worker or WASM.
-   Exercise Settings and the Bridge on a fresh install and in a browser profile
    previously populated by SQLite. Confirm manual sync, storage errors, console
    output and authenticated error reporting still work.
-   Update the test guide and catalog recovery instructions. Verify PHP asset
    registration, TypeScript globals and mocks agree with the build.

## Verification

The release archive passed integrity checks without the old worker or WASM. A first
hydration test preserved the previous OPFS directory and unrelated site storage. See
the [milestone results](../datacore-indexeddb.md#verification-results).
