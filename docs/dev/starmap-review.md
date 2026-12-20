# Starmap playtest on feat/astra-dream

## Bridge controls and visual review

The ship is the default orbit center. Drag to rotate, Shift-drag or right-drag
to pan, and use the wheel to zoom. Pinch or drag with two fingers on touch.
Ship or Home returns to the ship. An active jump opens on the ship and
its next stop so the instruments stay distinct on a narrow bridge.
The automatic view follows bends until the pilot takes control. On the
390 px test route the first lock had 108 px between centers, up from
about 40 px when aiming at the final star.
Route or R fits the itinerary and aligns the rings with the destination.
After arrival it uses the origin as the opposite endpoint. With the
map focused, use arrows to rotate, Shift and arrows to pan, plus and minus
to zoom, and / to find a star. A crowded tap opens a list of nearby fixes.
System switches to a compact strip ordered by recorded distance in AU.
Back restores the previous view in LY.

I reviewed the 1440 × 900 bridge, the expanded map with the sidebar closed
and a 390 × 844 touch viewport. Classic keeps the original selection menu
and gimbal. Sky emphasizes light and shadows. LCARS uses flat spectral
marks. The curved panel is a separate Storybook component. The distant
band follows camera orientation without translating with nearby stars.

Distance labels use the same coordinate space as the navigation computer
and the cost preview. There is an existing catalog unit discrepancy.
Star::cartesian3D() passes through precomputed parsec coordinates as
game light-years. For Ross 128 the catalog lists 3.3553 pc and 10.9435 ly.
The game uses 3.36 ly. Changing that scale would affect routes and prices,
so this implementation preserves the server geometry.

The continuous range blend left two competing circles visible at rest.
A single perpendicular circle now hands off to another measured radius
in 84 ms. Reversing the change takes about 18% of zoom travel. Reduced
motion switches immediately. Continuous wheel input previously restarted
the camera easing and delayed movement. The camera now applies every
delta and paints at most once per animation frame.

In grayscale, a single sweep ring and open gap distinguish a search from
a confirmed leg. Opposed arcs and a thick line closing from both ends
indicate phase lock. The ordered system strip replaced a crowded orbital
diagram. Its body order and recorded distances are meaningful. Spacing
is schematic. Focused findings use names, quantities and recovery actions.

## Action instruments

The same instrument sits around the ship on the chart and around its star
in the system strip. The idle brackets return when work ends. Only the
small foreground SVG animates. Motion pauses for hidden tabs, overdue
checkpoints and reduced motion. The sweep fraction and lock angle depend
on the action clock. Decorative motion cannot move those values.

| Action          | Instrument                                                                                              |
| --------------- | ------------------------------------------------------------------------------------------------------- |
| Route scan      | A lilac echo leaves the ship. The ring on the target shows sweep progress.                              |
| Jump            | Ship bars sweep from 90° to the measured angle. Two arcs rotate at a fixed radius around the next stop. |
| System survey   | A violet arm rotates over four segments.                                                                |
| Resource search | Amber ticks sweep from side to side.                                                                    |
| Mining          | Paired amber chevrons move down.                                                                        |
| Salvage search  | Four teal contacts expand inside square corners.                                                        |
| Salvage         | Opposing teal jaws close around the star.                                                               |

Storybook's Indicators / Action Ring comparison puts the bridge's
Continuous set alongside two experiments. Field tracks a point of light
along a thin arc. Register uses broad bands of color. Each sample has one
moving layer. Each end of the phase lock has a separate mark. Expand a
row to compare the reasoning behind the three marks. The Action research section lists the references for each family.

The bridge instrument recording uses browser-side action replay, including
the mining and salvage previews. The main journey with Sable uses the game
resolvers and the Continuous instruments. Mining and salvage reach the
draft stage in that recording. The earlier Zenith recording is archived.

## Journey and authority

The local WordPress bridge and private Reverb subscriptions ran with test
pilots. A local WP-CLI driver moved test checkpoints forward and controlled
random rolls for reproducibility. It used the game resolvers and broadcasts.
The bridge clock was advanced separately to see an overdue checkpoint.
Normal action timing, prices and cancellation rules remain in effect.

-   Sable scanned from Sol to Ross 128. Reloading restored the sweep
    reading and later the first missed sweep. Three confirmed connections
    closed the gap, one waypoint at a time. The action stores one counter
    for missed sweeps. It adds no history rows for unsuccessful cycles.
    Scans created before that counter start at zero. A stopped attempt
    without a connection cannot offer a confirmed jump.
-   The ship held at Sol past the displayed deadline. Three server
    confirmations changed the ship position. The camera brought the next
    stop into view at each turn. Reloading at Ross 128 gave the same result.
-   Dawn, Dusk and Shade were offline during the jump. Dawn later saw a
    possible event near Sol. Dusk saw one near Ross 128. Shade missed it.
    The database held three leg receipts and two observations. Nine minutes later Dawn still saw one report, now aged. Private
    history returns only the local node and time. It refreshes on tab
    return, the browser online event and every visible minute.
-   A half-complete survey survived reload. Seven more checkpoints
    revealed the other two bodies. Browser offline emulation alone did
    not stop Reverb frames in this test. Both focused searches persisted
    across reload. Sable inspected a planet, found a 79-unit copper deposit
    and an ACU Mk I, then opened both recovery drafts.
-   On the return trip, the test closed the socket and advanced two legs.
    The bridge remained on leg one until reconnection, then resumed at
    the third lock. Route framed the whole itinerary. The last leg
    returned the ship to Sol. A separate low-power run failed before
    starting leg two. Reload preserved waypoint 3878, the recharge
    message and access to the destination menu. Only leg one emitted.

The observations above describe a retired experiment. [DB-05](../../.plans/tasks/db-05-preserve-drive-observations-on-failure.md)
removed the jump-triggered samples. [SCAN-27](../../.plans/tasks/scan-27-prototype-receiver-side-ship-scans.md)
tracks the receiver-side design.

## Performance

Headless Chromium, 3,679 catalog stars, 1440 × 900. The table counts
connected canvas clears. Task share is the browser's main-thread task
duration divided by elapsed time for the bridge. It does not measure
machine CPU or displayed frame rate. Orbit used 180 pointer steps.
Steady samples used a direct Chromium DevTools connection and replayed
recorded actions in the local browser store between percentage changes.
Opening a second tab changed the document visibility to hidden. Both
live SVG layers paused and the tab reported visible on return. The
orbit samples used Playwright with the same catalog and viewport.

| Bridge state       | Seconds | Map draws | Task share |
| ------------------ | ------: | --------: | ---------: |
| Classic orbit      |    3.04 |       178 |     51.50% |
| Sky orbit          |    3.04 |       178 |     43.37% |
| LCARS orbit        |    3.02 |       178 |     34.17% |
| Idle               |       8 |         0 |      0.42% |
| Route scan         |       8 |         0 |      6.10% |
| Phase lock         |       8 |         0 |      8.46% |
| Hidden during lock |       8 |         0 |      0.33% |

In a separate Playwright comparison the animated scan and lock cost
7.27% and 11.26% of main-thread time. Hinting that only the small live
layer changes brought those readings to 6.91% and 9.33%. Reduced motion
measured 4.04% and 4.71%. These short samples vary with browser load.
Keep the moving SVG layer isolated. Scan readings now update without a
catalog repaint. Only whole percentage changes alter the painted jump
line. A shader pulse on a shared canvas would still require frames
while a ship sits at a node for hours.

With synthetic wheel events every 4 ms for two seconds, the map painted
121 times. The maximum animation frame interval was 16.8 ms with no
reported long tasks. No camera motion continued after releasing the wheel.

The former WebGL bridge in the same headless environment recorded seven
clears in 4.47 seconds for scanning and seven in 4.25 seconds for jumping,
both near 100% task share. Idle task share was 0.22%. The earlier orbit
run timed out. Software WebGL and the two rendering paths make these
figures specific to this setup.

## Checks and local evidence

PHP analysis and lint, TypeScript and JavaScript lint passed. Wpunit
passed 1,021 tests with 10,471 assertions. Vitest passed 1,279 tests.
The existing Datacore Playwright suite passed 26 tests. Bridge playtests
used separate local Chromium scripts. The local gallery in
artifacts/nav36/final/index.html includes the 84-second Sable journey,
the interactive Continuous preview, the zoom recording and full-size
stills. The recordings use test pilots. The latest rendering optimization
keeps exact instrument progress separate from the painted route and
rounds displayed sweep percentages down.
