---
status: done
area: navigation
priority: p2
---

# Define the star catalog wire format

## Problem

The size experiment used one local sky. Its timestamp and precision assumptions can
lose data on another Origin. A decoder also needs to tell a new edition of the sky
from an incompatible file format.

## Proposed solution

Use the compact JSON layout selected after the
[nav-39 comparison](nav-39-investigate-progressive-star-map-loading.md#follow-up).
Define ordering, units, null values, limits and rejection rules in the
[v1 contract](../../docs/dev/star-catalog.md). Preserve all system and star fields
used by the existing navigation models.

## Verification

PHP produced the reference bytes and digest for the empty and multi-star fixtures.
TypeScript decoded the same bytes and rejected malformed rows, unsafe numbers,
unsupported versions, bad joins and truncated files. Reversed input produced the
same digest. A read-only comparison matched 3,873 systems and 4,060 stars to the
seeded Origin's REST data.

The remaining progressive loading experiments in nav-39 can use the same contract.
Publication, cache replacement and startup remain separate milestone tasks.
