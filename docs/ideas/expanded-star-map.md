# Expand the star map

A pilot at Sol searches for Polaris. The camera moves toward a faint point. Nearby
stars separate as the view closes in, and the pilot can inspect Polaris before the
rest of the sky has downloaded. Home brings the ship and its active route back into
view. Finding Polaris on the map still leaves the pilot with the work of charting a
route there.

Try a **500 light-year radius around Sol** in one continuous space. Keep the full
public catalog in Datacore over time. A pilot should be able to use the local map as
soon as the ship, nearby systems and active route are ready.

## How much sky do we have?

The [catalog generator](../../bin/generate-star-catalog.php) already accepts a
distance limit. Using the original
[HYG v4.2](https://www.astronexus.com/projects/hyg) and planet data gives these
cumulative counts.

| Radius from Sol |  Stars | Stars with names | Planets in the catalog |
| --------------- | -----: | ---------------: | ---------------------: |
| 100 ly today    |  4,060 |              158 |                    373 |
| 200 ly          | 11,976 |              291 |                    765 |
| 500 ly          | 42,735 |              441 |                  1,014 |
| 1,000 ly        | 78,807 |              482 |                  1,047 |

These are catalog records. Companions can share a navigation node. The current
Origin has 3,873 systems and draws 3,679 primary stars when all are in view. The 500
ly sample includes Polaris and Betelgeuse. Coverage thins with distance, so check
how far apart destinations are near the frontier before choosing a radius.

The table uses astronomical distances.
[Navigation currently treats precomputed parsec coordinates as light-years](../dev/starmap-review.md#bridge-controls-and-visual-review).
That puts the current boundary about 31 game light-years from Sol. Use the existing
navigation scale for the first comparison. Changing it would affect established
routes, travel times and costs. Decide that separately before choosing sector
dimensions or camera limits.

## Ship compact data with the plugin

Use [compact JSON](binary-star-catalog.md#what-compact-json-changes) for the
plugin's seed data. Store the field order once and encode stars and planets as rows
linked by catalog ID. A local experiment reconstructed all fields in the current
seed, including metadata and all 373 planets, from 752,115 bytes of JSON. The
formatted source takes 3,330,907 bytes. Ship plain JSON and leave transfer
compression to the server.

Keep the [Bridge snapshot](../dev/star-catalog.md) specific to each Origin. Its
371,171-byte example contains WordPress post IDs and navigation node IDs assigned
during seeding. It omits details the seed needs. An expanded import should preserve
existing IDs, coordinates, routes, discoveries and
[public star pages](public-star-pages.md).

## Load the neighborhood first

Divide space into fixed 3D sectors. A sector groups data for loading. Crossing a
boundary during ordinary travel takes no special action. A ship at the corner of a
sector should see its closest neighbors on every side. Keep companions with their
system even when they straddle a boundary.

1. On a cold visit, load the ship's surroundings and every endpoint needed for the
   active route, including a ship stopped at a waypoint. Fetch the pilot's
   authorized discoveries and connections separately.
2. Let a search, a pan or a new destination move sectors to the front of the
   download queue. A small index of public names, catalog IDs and sector locations
   could make distant stars searchable immediately.
3. Fill Datacore in the background while the Bridge is open. Resume unfinished
   downloads on the next visit. Reuse unchanged sectors and keep the camera,
   selection and route steady as new data arrives.

An Origin manifest could list sector bounds, versions, sizes and hashes. Verify each
sector before storing it. Track which sectors are ready and only mark the whole
catalog complete once every part of that revision is present. Missing data must
never imply a route is unavailable. Keep hidden systems, waypoints, wormhole
discoveries and player routes out of shared files and search indexes.

## Draw what the camera can see

Use distance from the camera and apparent size to choose how much detail to draw. A
pilot exploring far from the ship should see that neighborhood in full detail.

-   **Nearby stars** keep their colors, markers, labels and selection. Keep the
    ship, selected target and active route identifiable at any zoom.
-   **Distant catalog stars** can share a batch of simple points at their actual 3D
    positions. Preserve parallax as the camera moves. Fade between levels of detail
    so a star stays in place as it becomes selectable.
-   **The galactic background** can keep its
    [existing panorama](../../resources/packages/astrometric/src/components/sky/light.ts).
    It follows camera rotation and has no local parallax.

Limit ordinary zoom so pilots can see the surrounding region without pulling back
far enough to expose the spherical catalog boundary. Test the view near the outer
edge too. A zoom limit alone cannot hide the cutoff from a ship already there.
Preserve distant search, route framing and the return to the ship. Use the same
selection rules on the public map and the Bridge (nav-56).

## What to measure

In an isolated Chromium test, the Classic canvas rotated around Sol at 1280 × 720
with labels off. Each run measured 90 frames after 20 warmup frames. The larger
samples used primary stars from the generated catalog.

| Catalog radius | Default zoom | Maximum zoom out |
| -------------- | -----------: | ---------------: |
| 100 ly         |       60 fps |           60 fps |
| 200 ly         |       60 fps |           60 fps |
| 500 ly         |       60 fps |           31 fps |

At 500 ly the median draw took 7.1 ms at the default view and 29.5 ms fully zoomed
out. Repeat on the full Bridge and a phone before setting limits. Compare one
compact snapshot with sector loading under
[nav-39](../../.plans/tasks/nav-39-investigate-progressive-star-map-loading.md) and
[nav-46](../../.plans/tasks/nav-46-verify-star-catalog-loading-and-recovery.md).
Measure time to select a nearby star, see a complete active route and finish the
background sync. Check memory, frame times during downloads, interrupted transfers
and warm visits. Measure seeding and export costs on WordPress as well.

## Wormholes and future Origins

A wormhole could connect two distant points in the same space. A settlement at the
far end might depend on that shortcut for trade. If it closes, the settlement stays
on the map. Reaching it by conventional travel could take months. Distance and
access can create isolated communities even in a continuous universe.

Start with one Origin responsible for every sector. If load eventually requires
multiple Origins, sectors give us a possible way to divide ownership independently
of wormholes. Ordinary jumps could cross that boundary too. Ship handoff, in-flight
work and detection across boundaries would need their own design. None of that is
needed to try a larger map.
