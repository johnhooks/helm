---
status: done
area: ui
priority: p1
---

# Open public star pages

## Problem

A visitor could see a star on the map but could not share a page about
it or read its history without a pilot account.

## Proposed solution

Give published stars public WordPress permalinks and comment support.
Resolve catalog IDs to public links through the star collection. Let a
theme move the [map](../../resources/packages/astrometric/src/public-map.ts)
to a selected star and follow map selections without loading the Bridge.

Keep visitor comments and pingbacks closed on newly seeded stars. Keep
private navigation data out of the public page.

## Implementation

Implemented in `133d0bc` and `c54dd29`. The
[post type tests](../../tests/Wpunit/PostTypes/PostTypeRegistryTest.php)
and [repository tests](../../tests/Wpunit/Stars/StarRepositoryTest.php)
cover public access, lookup, protected stars and submission defaults.
