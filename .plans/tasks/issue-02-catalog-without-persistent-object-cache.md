---
status: draft
area: navigation
priority: p3
---

# Evaluate catalog loading without a persistent object cache

## Problem

The Bridge can reuse a compact snapshot across requests on sites with
persistent object caching. The default WordPress cache lasts one request.
Those sites still use paginated REST for a cold map.

## Proposed solution

Measure cold and warm visits on an ordinary WordPress installation.
Compare the current REST path with a database-backed transient and a
generated file. Include regeneration time, invalidation, storage limits
and the cost of maintaining another path. Keep REST if the benefit is
small. Preserve private routes and never require a particular cache plugin.
