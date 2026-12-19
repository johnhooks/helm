---
status: draft
area: navigation
priority: p2
---

# Share star selection across maps

## Problem

On the theme's public map, clicking a labeled star can open a different
system when several stars line up in the same view. A visitor should be
able to trust that the name they click is the system they will visit.

The [public map](../../resources/packages/astrometric/src/components/sky/public-sky.ts)
already checks label bounds before picking the nearest projected point.
Reproduce the report there and distinguish a click on the text from one
on or near the marker. Trace the picked catalog ID through
[`helm:select-star`](../../resources/packages/astrometric/src/public-map.ts)
to the system the theme opens.

The [Bridge](../../resources/packages/astrometric/src/components/sky/sky.tsx)
only checks projected points. In a 1280 × 720 Classic view at Sol with
labels enabled, default zoom and yaw 0.3 radians, the center of Titawin's
label picked `HYG_118004`. That star was 8 pixels from the pointer and
Titawin's marker was 26 pixels away.

## Proposed solution

Use one selection function in the astrometric package for both maps.
Given the same visible markers, drawn labels and pointer input, both
maps should agree on the target or the ordered candidates.

-   Give a visible label priority over any star projected behind its text.
-   Honor a direct marker hit. For a near miss, favor a visibly labeled
    star among close candidates. A hidden or suppressed label has no priority.
-   Use the same ranking for hover, click and tap. Preserve touch tolerance,
    the Bridge's choice list for ambiguous hits and access to waypoints.
    Keep the public map usable without a pilot session.

## Verification

Test overlapping projections at different depths, including a label over
another star and a direct hit on the neighboring marker. Check both maps
with a mouse and touch after rotating and zooming. Verify that dragging
does not select a star, that the theme opens the expected catalog ID and
that the Bridge opens the corresponding target menu.
