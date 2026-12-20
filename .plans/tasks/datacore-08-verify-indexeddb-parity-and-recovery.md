---
status: done
area: testing
priority: p1
depends_on:
    - datacore-07-retire-sqlite-and-worker-assets
---

# Verify cross-tab consistency and recovery

## Problem

Repository tests alone cannot prove that indexed storage, live discovery
updates, WordPress selectors and the rendered map agree across tabs.

## Proposed solution

Run the [verification matrix](../datacore-indexeddb.md#evidence-required)
against `07aecb7` and the native IndexedDB production build. Exercise
real browser transactions, Web Locks and BroadcastChannel in multiple
tabs sharing a profile. Use SQLite as the reference for single-tab
behavior. Use the [shared cache scenarios](datacore-01-share-persistent-cache-across-tabs.md#validation)
for the intended behavior across tabs.

## Validation

-   Run the repository and navigation suites, Playwright, type checks,
    lint, production build, PHP analysis, PHP lint and WordPress tests.
    Record retired SQLite savepoint cases and verify native rollback.
    Verify commit timing, late aborts and upgrades blocked by older tabs
    in a real browser. Confirm Settings makes no automatic map requests.
-   Verify login, direct Bridge and Timeline loads, search and selection,
    companion details, route previews, mid-jump reload, active route
    rendering, back navigation, Settings and the anonymous public map.
-   Exercise live route discovery over WebSocket and Heartbeat, concurrent
    cold loads, tab handoff, interrupted imports, storage failure, retry,
    player changes and Origin changes. Confirm gameplay and saved actions
    survive cache replacement.
-   Record the results for both Bridges and Settings after each change.
    Compare visible route previews, counts and catalog data with the
    committed snapshot. Include a missed notification, a failed write,
    a same-count replacement and closing the original writer. No surviving
    tab should need a manual refresh.

## Verification

The complete test run and local browser results are recorded in the
milestone. Browser coverage was limited to Chromium.
See the [milestone results](../datacore-indexeddb.md#verification-results).
