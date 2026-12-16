---
status: draft
area: navigation
priority: p2
---

# Investigate progressive star map loading

## Problem

On a first visit, the Bridge waits for every page of nodes and embedded
stars, the pilot's connections and a Datacore transaction before showing
the map. A pilot checking a scan or a jump mostly needs the ship, nearby
systems and the active route. A return visit can reuse the saved map.

In three local browser runs, the first map canvas appeared after 1.33,
1.34 and 6.38 seconds with an empty cache. All eight sequential node
requests together took 0.52 to 0.54 seconds per run. In the slow run the
first request started after 5.66 seconds. Reloads took about 0.33 seconds
and fetched no node pages. A visible canvas alone does not tell us when
a pilot can select a star.

One failed cold load reported a fetch error on the second page of nodes
and then a Bridge render error. The local proxy logged a canceled request
at the same time. Track failed requests separately from slow startup.

## Proposed solution

Compare the current bulk sync with two alternatives. First, see whether
starting the existing fetch earlier can overlap script and worker startup.
Then evaluate showing the ship's neighborhood and active route first,
including distant targets and waypoints, while the remaining stars arrive
in batches. Keep the camera, selection and route indicators stable as the
map fills in.

Measure time to the first usable map and to a complete catalog on cold
and warm visits, including a slower connection. Separate asset loading,
Datacore startup, network requests, cache writes and rendering. Compare
request count, transferred bytes and server load.

Preserve the existing cache on failure. A partial catalog must never count
as a completed sync or imply a known route is unavailable. Check direct
Timeline visits, mid-jump positions and player-specific discoveries.
Interrupt page two of a cold load and verify that retrying can finish
without duplicate stars or lost connections. Recommend the approach that
measurably improves interaction time without slowing repeat visits.
