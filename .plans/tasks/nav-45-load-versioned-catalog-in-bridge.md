---
status: done
area: navigation
priority: p2
depends_on:
    - nav-42-publish-versioned-star-catalog-manifests
    - nav-43-decode-and-validate-star-catalogs
    - nav-44-separate-catalog-and-route-sync
---

# Load the versioned catalog in the Bridge

## Problem

Cold visits wait for sequential node pages. Warm visits need to reuse a complete
catalog while still picking up added stars and changes to a pilot's routes. An
unavailable snapshot must not prevent play.

## Proposed solution

Use the manifest to start loading early and reuse a validated local snapshot when
its Origin and digest match. Refresh the complete static catalog when the digest
changes. Keep pilot data current independently. Avoid duplicate loads across routes
and prevent a late response from replacing a newer catalog or a different pilot's
state.

Preserve the last valid cache on failure. Fall back to REST when the manifest or
file is missing, unsupported or invalid. Record the failing stage through Helm's
existing diagnostics. Keep star selection, camera, route indicators and direct
Timeline visits working throughout startup. Verify a warm visit transfers no
unchanged catalog or node pages.

## Verification

The [loader](../../resources/packages/nav/src/load-navigation.ts) is used on map and
direct Timeline visits. The authenticated browser check selected Proxima Centauri,
opened Timeline and returned to the map with one cold catalog request and zero warm
transfers. The homepage, private ship subscription and sign-in passed.
[Browser tests](../../tests-e2e/catalog.spec.ts) cover corrupt bytes, interrupted
downloads, invalid manifests, a rejected late response and rollback. See the
[measurements](../../docs/dev/star-catalog.md#integrated-browser-measurements).
