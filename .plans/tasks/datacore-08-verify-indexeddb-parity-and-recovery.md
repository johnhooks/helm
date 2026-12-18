---
status: ready
area: testing
priority: p1
depends_on:
  - datacore-07-retire-sqlite-and-worker-assets
---

# Verify IndexedDB parity, performance and recovery

## Problem

Repository tests alone cannot prove that indexed storage, live discovery
updates, WordPress selectors and the rendered map agree across tabs.

## Proposed solution

Run the [verification matrix](../datacore-indexeddb.md#evidence-required)
on the production build. Record baseline and candidate revisions,
browser versions, fixture sizes, network conditions and results. Use
ordinary and larger skies. Explain any material differences before
closing the milestone.

## Validation

- Run the repository and navigation suites, Playwright, type checks,
  lint, production build, PHP analysis, PHP lint and WordPress tests.
  Reconcile all baseline cases, including the nested rollback test.
- Verify login, direct Bridge and Timeline loads, search and selection,
  companion details, route previews, mid-jump reload, active route
  rendering, back navigation, Settings and the anonymous public map.
- Exercise live route discovery over WebSocket and Heartbeat, concurrent
  cold loads, tab handoff, interrupted imports, storage failure, retry,
  player changes and Origin changes. Confirm gameplay and saved actions
  survive cache replacement.
- Compare medians for cold and warm selection, sync, route availability,
  peak memory, bundle sizes and network requests. Link repeatable evidence
  and any remaining concerns from the milestone.
