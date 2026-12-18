---
status: done
area: navigation
priority: p2
depends_on:
  - nav-41-generate-origin-star-catalog-snapshots
---

# Publish versioned star catalog manifests

## Problem

A prebuilt catalog can fall behind the Origin after a seed, import or
edit. A stable URL can leave pilots using the wrong sky indefinitely.

## Delivery

Use the persistent WordPress object cache. Build on a cache miss and
publish the validated payload before the small manifest. Include the
manifest in the Bridge bootstrap. Require login and the current digest
for the payload. Invalidate on changes to stars and their system links.
Let old versions expire. Keep existing REST pages available where there
is no persistent cache. Track alternatives in
[issue-02](issue-02-catalog-without-persistent-object-cache.md).

## Verification

The [controller tests](../../tests/Wpunit/Rest/CatalogControllerTest.php)
cover visibility, stale URLs, changes during generation, independent
ship and waypoint changes, failed builds and cache eviction. On a seeded
Origin with Redis the Bridge supplied a 294-byte manifest for a 371,171-byte
payload. A second WordPress process reused the manifest without querying
the catalog. The authenticated download matched the advertised digest
on a hit and after evicting or corrupting the payload. Guests received
401. The [Bridge loader](nav-45-load-versioned-catalog-in-bridge.md) will
consume the manifest after shared and private cache writes are separated.
