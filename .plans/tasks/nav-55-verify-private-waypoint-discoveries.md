---
status: done
area: testing
priority: p1
depends_on:
    - nav-51-authorize-player-navigation-targets
    - nav-54-refresh-private-maps-across-tabs
---

# Verify private waypoint discoveries

## Problem

A filtered map can conceal an API disclosure. Correct server responses
can still leave private coordinates in a previous browser session. A
single pilot with a populated graph cannot demonstrate isolation.

## Proposed solution

Automate the [two-pilot flight](../private-node-discoveries.md#the-flight-to-prove)
with a deterministic shared waypoint. Compare actual node and edge IDs,
times and authorized totals across the Origin, the APIs and Datacore.
Exercise both separate browser sessions and account changes in one
profile. Keep negative checks alongside successful discovery and travel.

## Acceptance criteria

-   Verify clean installation and progress after reload. Cover an interrupted
    scan, rollback, retry, action cleanup, a second ship in a simulation fixture,
    an occupied waypoint and an in-flight reload.
-   Demonstrate that guessed IDs disclose no hidden location through REST,
    related resources, player abilities, planning or action submission.
    Verify independent discovery reuses the same world records.
-   Exercise the [catalog](../../tests-e2e/catalog.spec.ts), paged
    fallback, [cross-tab recovery](../../tests-e2e/datacore-tabs.spec.ts),
    missed events, stale responses, manual sync and anonymous map.
-   Update the [catalog guide](../../docs/dev/star-catalog.md) and
    [abilities guide](../../docs/dev/abilities.md). Record the tested
    revision, commands, results, fixtures and outstanding risks in the
    milestone. Include WordPress and simulation tests, browser suites,
    type checks, lint, static analysis and a production build.

## Verification

All suites and static checks passed. See the [flight evidence](../private-node-discoveries.md#verification) for fixture limits, live checks and remaining risks. PHP and JavaScript review traced the interrupted checkpoint, discovery timestamps and browser reads. Updated the browser fixture to use the current pilot’s rows and edge timestamp.
