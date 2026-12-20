---
status: active
area: navigation
priority: p2
---

# Investigate progressive star map loading

## Problem

On a first visit, the Bridge waits for every page of nodes and embedded stars, the
pilot's connections and a Datacore transaction before showing the map. A pilot
checking a scan or a jump mostly needs the ship, nearby systems and the active
route. A return visit can reuse the saved map.

In three local browser runs, the first map canvas appeared after 1.33, 1.34 and 6.38
seconds with an empty cache. All eight sequential node requests together took 0.52
to 0.54 seconds per run. In the slow run the first request started after 5.66
seconds. Reloads took about 0.33 seconds and fetched no node pages. A visible canvas
alone does not tell us when a pilot can select a star.

One failed cold load reported a fetch error on the second page of nodes and then a
Bridge render error. The local proxy logged a canceled request at the same time.
Track failed requests separately from slow startup.

## Proposed solution

Compare the current bulk sync with three alternatives. First, see whether starting
the existing fetch earlier can overlap script and worker startup. Then evaluate
showing the ship's neighborhood and active route first, including distant targets
and waypoints, while the remaining stars arrive in batches. Keep the camera,
selection and route indicators stable as the map fills in. Finally, compare a single
prebuilt snapshot in compact JSON and the
[proposed binary format](../../docs/ideas/binary-star-catalog.md).

The [star catalog milestone](../star-catalog.md) grew out of the ship scheduler
browser checks. One cold visit timed out before any observed node request. Time
worker startup separately and verify whether that failure is independent of catalog
loading.

Measure time to the first usable map and to a complete catalog on cold and warm
visits, including a slower connection. Separate asset loading, Datacore startup,
network requests, cache writes and rendering. Compare request count, transferred
bytes and server load.

Preserve the existing cache on failure. A partial catalog must never count as a
completed sync or imply a known route is unavailable. Check direct Timeline visits,
mid-jump positions and player-specific discoveries. Interrupt page two of a cold
load and verify that retrying can finish without duplicate stars or lost
connections. Recommend the approach that measurably improves interaction time
without slowing repeat visits.

## Bridge baseline at `93315b2`

Use a signed-in pilot at Sol with two known edges and an idle ship. Start each pair
in a fresh Chromium context with only the login cookies. Open the Bridge directly,
search for Proxima Centauri and press Enter when the matching result appears.
Observe the canvas and the selected star's menu in the DOM. Repeat in the same
context. Do not start a ship action.

These are medians in milliseconds. First request, canvas and menu are relative to
navigation start. The node span runs from the first request start to the last
response end. Worker init and the first Datacore transaction are message round trips
and fall within the overall timings. The menu time includes Playwright interacting
with the search control.

| Network and cache | Runs | Worker init | First node request | Node span | First transaction | Canvas |  Menu |
| ----------------- | ---: | ----------: | -----------------: | --------: | ----------------: | -----: | ----: |
| Local cold        |    5 |          53 |                492 |       454 |                69 |  1,143 | 1,440 |
| Local warm        |    5 |          21 |               none |         0 |                10 |    366 |   414 |
| Throttled cold    |    3 |         330 |              2,182 |     2,440 |                67 |  4,998 | 5,059 |
| Throttled warm    |    3 |          23 |               none |         0 |                 8 |    550 |   594 |

Chromium network emulation used 80 ms latency, 10 Mbps down and 5 Mbps up. Each cold
visit fetched 2,199,524 encoded body bytes across eight node pages. All visits
reached the target menu. The earlier startup timeout did not recur. Warm visits
still fetched unchanged edges, tracked in
[nav-44](nav-44-separate-catalog-and-route-sync.md).

## Follow-up

The
[five-strategy comparison](../../docs/ideas/binary-star-catalog.md#bridge-comparison)
and
[gzip measurements](../../docs/ideas/binary-star-catalog.md#what-compact-json-changes)
show a substantial gain from a prebuilt file and little difference between compact
JSON and binary. Use the [v1 contract](../../docs/dev/star-catalog.md) for future
measurements against the integrated Bridge.

The [cache tests](../../tests-e2e/cache.spec.ts) now abort page two on a fresh
visit. The incomplete first page leaves no sync marker or stored node. Retrying
restores two stars and a path through a waypoint exactly once. All 14 cache tests
passed.

The
[integrated comparison](../../docs/dev/star-catalog.md#integrated-browser-measurements)
also exercised a direct Timeline visit and a simulated pilot in transit. A
neighborhood-first comparison and timing the complete active route remain open.
