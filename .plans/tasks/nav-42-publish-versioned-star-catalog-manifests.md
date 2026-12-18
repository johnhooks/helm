---
status: draft
area: navigation
priority: p2
depends_on:
  - nav-41-generate-origin-star-catalog-snapshots
---

# Publish versioned star catalog manifests

## Problem

A prebuilt catalog can fall behind the Origin after a seed, import or
edit. A stable URL can leave pilots using the wrong sky indefinitely.
Building a snapshot on the first map request moves the delay to that pilot.

## Proposed solution

Rebuild after a completed seed or relevant catalog change. Coalesce bulk
edits and handle changes during a build. Publish validated files atomically
and advertise the active digest, URL, byte length, counts and format in
the Bridge bootstrap. Scope versions to the Origin. Changes to ships,
edges and waypoints must leave the snapshot alone.

Support immutable caching for safe content and a mutable manifest. Handle
revoked visibility, old file cleanup, simultaneous builds, failed writes
and unavailable storage. Keep the REST path usable during installation or
recovery. Test an added star, a rename, removal and failed regeneration.
Keep the opt-in theme map and existing REST contracts working.
