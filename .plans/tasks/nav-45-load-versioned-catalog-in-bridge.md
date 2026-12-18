---
status: draft
area: navigation
priority: p2
depends_on:
  - nav-42-publish-versioned-star-catalog-manifests
  - nav-43-decode-and-validate-star-catalogs
  - nav-44-separate-catalog-and-route-sync
---

# Load the versioned catalog in the Bridge

## Problem

Cold visits wait for sequential node pages. Warm visits need to reuse
a complete catalog while still picking up added stars and changes to a
pilot's routes. An unavailable snapshot must not prevent play.

## Proposed solution

Use the manifest to start loading early and reuse a validated local
snapshot when its Origin and digest match. Refresh the complete static
catalog when the digest changes. Keep pilot data current independently.
Avoid duplicate loads across routes and prevent a late response from
replacing a newer catalog or a different pilot's state.

Preserve the last valid cache on failure. Fall back to REST when the
manifest or file is missing, unsupported or invalid. Record the failing
stage through Helm's existing diagnostics. Keep star selection, camera,
route indicators and direct Timeline visits working throughout startup.
Verify a warm visit transfers no unchanged catalog or node pages.
