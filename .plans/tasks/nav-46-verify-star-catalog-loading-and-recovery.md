---
status: active
area: testing
priority: p2
depends_on:
    - nav-45-load-versioned-catalog-in-bridge
---

# Verify star catalog loading and recovery

## Problem

Smaller payloads do not guarantee faster interaction. The original slow
run spent most of its time before the first node request. A separate
browser timeout during scheduler checks had no observed catalog request.

## Proposed solution

Repeat the baseline on the same Origin with cold and warm caches, a
slower connection and a larger sky. Compare paged REST, one compact JSON
snapshot and binary with the same static data. Report time to select a
star, resolve the active route and finish sync, plus request counts,
transfer size, server work, decode time, cache writes and peak memory.

Exercise a catalog update between visits, interrupted downloads, stale
manifests, corrupt bytes, worker startup failure, pilot changes and
recovery through REST. Verify map and route parity and unchanged public
map behavior. Document rebuild, diagnosis and rollback. Recommend the
simplest measured improvement and record remaining startup delays.

## Progress

[Integrated runs](../../docs/dev/star-catalog.md#integrated-browser-measurements)
cover the current sky, direct Timeline, a simulated mid-jump reload and
cold and warm selection. The [browser suite](../../tests-e2e/catalog.spec.ts)
exercises fallback, digest changes, rollback and pilot switching. The
[operator guide](../../docs/dev/star-catalog.md#browser-storage-and-recovery)
covers diagnosis, cache replacement and rollback.

Still measure larger skies, worker startup failure and end-to-end memory,
decode, write and active-route timings. Compare with the prototype data
and investigate the roughly two seconds before the first sky request on
the throttled cold path.
