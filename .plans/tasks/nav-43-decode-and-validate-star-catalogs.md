---
status: done
area: navigation
priority: p2
depends_on:
    - nav-40-define-star-catalog-wire-format
---

# Decode and validate star catalogs

## Problem

The current navigation client accepts REST models. A malformed JSON payload could
allocate excessive memory, produce invalid joins or stall the main thread before a
pilot can use the map.

## Proposed solution

Build on the [v1 decoder](../../resources/packages/nav/src/catalog.ts). Verify the
expected digest, version, counts, lengths and relationships before handing data to
Datacore. Bound memory use and reject unsupported or malformed files with a useful
Helm error. Avoid copying the full sky between threads where possible.

Read the shared fixtures and compare every field with the expected data. Exercise
corrupt, oversized and truncated inputs. Measure decode and lookup cost for node
IDs, star IDs and catalog IDs against current queries. Only retain extra indexes if
they improve actual map interactions.

## Verification

The [decoder tests](../../resources/packages/nav/src/catalog.test.ts) cover both
fixtures, bad manifests, malformed data, chunked delivery, truncation, excess bytes,
partial responses and interrupted reads.
[Measurements](../../docs/dev/star-catalog.md#export-and-lookup-measurements) on the
production export put median decode time at 6.56 ms. Keep the existing SQLite
indexes. Revisit worker placement if browser profiling shows decoding blocks
interaction.
