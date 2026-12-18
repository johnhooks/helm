---
status: done
area: navigation
priority: p2
depends_on:
    - nav-53-sync-private-nodes-with-routes
---

# Refresh private maps across tabs

## Problem

The Bridge can retain an old selection, waypoint label or cached path
after the pilot changes. A map built solely from edge endpoints can
also omit known locations with no route.

## Proposed solution

Render authorized nodes independently of route availability. Refresh
the affected [navigation store](../../resources/packages/nav/src/store/resolvers.ts)
selectors, map, route previews, Timeline labels and Settings counts from
committed Datacore records. Follow the [cross-tab design](../datacore-indexeddb.md).
Keep camera and selection local to each tab. Clear inaccessible state
when the pilot or Origin changes.

## Acceptance criteria

-   Deliver a discovery to one of two Bridges for the same pilot. Both
    maps and open Settings update without a reload or a second server
    event. Repeat in reverse and after a missed notification.
-   A known isolated waypoint renders without a fabricated connection
    or usable jump. A later edge updates the preview and path.
-   Switching accounts clears private labels, selections, counts and
    draft paths before the next pilot sees the map. Late events from
    the previous account cannot restore them.
-   Notifications carry no private graph data. Opening Settings remains
    read-only until manual sync. Preserve anonymous map behavior.

## Verification

Passed 1,395 Vitest and 22 Chromium tests, types and changed-source lint. Reviewed navigation selectors through Sky, Timeline and jump availability. Tested two Bridge stores and Settings, an isolated waypoint, reverse route delivery, missed broadcasts, late reads and pilot reset. WordPress reloads the document on sign-in, recreating draft and camera state.
