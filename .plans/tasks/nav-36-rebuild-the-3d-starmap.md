---
status: active
area: navigation
priority: p1
---

# Rebuild the 3D starmap

## Goal

Rewrite Helm's starmap on `feat/astra-dream` so a pilot can explore a beautiful
three-dimensional sky, discover a way through it, survey a system and jump to
another star. Make the map the place where pilots understand their ship's work.
After a night away, a pilot should be able to find their ship, see what changed
and decide what to do next without opening the log.

## Problem

The bridge draws a line straight to a scan target even when the route is
unknown. Local discoveries live in a separate records view. A jump can take
hours while the ship marker stays still. The map gives these very different
activities too few visual clues.

## Proposed solution

### Give the sky depth and a sense of scale

Open on the ship's home star in the foreground. Let its corona fall away as
the pilot pulls back, revealing nearby stars at different depths and the faint
band of the galaxy beyond. Use the real catalog positions, spectral colors,
parallax and generous dark space. Let bright stars bloom while faint neighbors
remain individually selectable. Reserve Helm's LCARS colors for instruments,
selection and work.

Make orbiting, panning, zooming and picking a crowded group of stars feel
precise. Offer a single gesture to return to the ship or frame its active
route. Let the pilot move from the neighborhood into a system and back
without losing their bearing. Label the change of scale between light-years
and astronomical units. Preserve camera control when a live update arrives.

### Make each action recognizable from the map

**Find a path.** Aim a translucent lilac sweep from the last confirmed point
toward the target. Leave the unknown gap open. As the server confirms each
waypoint, settle its connection into the chart and move the search onward.
Show the next checkpoint, current sweep and discovery chance where available.
A completed sweep can miss. Keep every confirmed segment visible after a
partial result and keep the ship at its actual node.

**Survey a system.** Move close enough to see a scan sweep around the star.
Let known planets and belts resolve into a spatial display using recorded
orbital distances. Distinguish schematic placement from measured positions.
Show structural coverage, then let the pilot focus on resources or salvage.
Show effort, draw and new observations for those searches. Keep undiscovered
objects hidden. Let pilots inspect findings and open recovery drafts directly.

**Make a jump.** Try calling the preparation time **phase lock**. A route scan
discovers where a ship can go. The drive then spends time aligning its warp
field with the next known node. The ship stays at the departure point while
two arcs of light slowly come into alignment. A pilot might read “Holding at
Sol · Aligning with Proxima Centauri · 42 min remaining.”

On a confirmed jump, let the two points appear to meet for a heartbeat. Light
falls away at the origin and blooms at the destination. The ship is there.
Repeat the alignment at each waypoint, keeping completed legs faint and future
legs quiet. A late checkpoint shows “Awaiting update.” A failed leg leaves
the ship at the last confirmed stop. Preserve current costs, timing and action
rules. Treat the name and visual treatment as proposals for review.

### Let another pilot notice the jump

Give each jump a chance to leave a private, time-stamped observation for
another pilot in PvP. Adapt the [DSP drive signatures](../../docs/dev/dsp.md#drive-signatures-and-the-oscillator-envelope-model)
to the proposed jump model. The older design puts sustained drive activity in
transit. Here the ship stays at the origin during alignment. Start by testing
a brief departure pulse and a fading arrival signature. Leave the visibility
of the longer alignment period open for playtesting.

The jumper sees their own drive activity. Another pilot might come back to
“Possible drive activity near Sol · 18 min ago” or see nothing. Show the age
and uncertainty of the observation. Keep the other ship's identity, exact
position, route and destination private. A past observation must remain
distinct from a ship currently present.

Have the Origin decide what each pilot observed, even with the bridge closed.
Exercise a jump with observers at both ends, a missed contact, a failed leg
and a delayed worker. Arrival requires a successful jump. Replaying an update
must never create another sighting. Keep this experiment limited to awareness.

## How to judge the rewrite

-   Play the full sequence on the real bridge. Select a distant star, discover
    a waypoint, follow a multi-leg jump, survey the destination and inspect a
    find. Keep drafts, confirmation, ship log and map in agreement.
-   Reload halfway through each action and reconnect after several checkpoints.
    Show the latest confirmed state immediately. Let pilots inspect what they
    missed without replaying hours of motion.
-   Check desktop, touch, keyboard and reduced motion. Make each activity
    distinguishable in a still image without relying on color alone. Preserve
    labels, route filters and access to the ship when the sidebar is closed.
-   Profile the full star catalog while navigating, idle, scanning and hidden.
    Keep interaction smooth and let the renderer rest between visible changes.
    Compare with the [existing performance concern](nav-20-investigate-route-animation-performance.md).
-   Deliver automated checks for action transitions and private observations,
    plus screenshots and a short recording of the journey from both pilots'
    perspectives. Review the visuals at actual bridge size.

## Implementation references

Start with the [bridge](../../resources/packages/bridge/src/routes/bridge.tsx),
[astrometric renderer](../../resources/packages/astrometric/src/components/star-field/star-field.tsx),
[public action data](../../resources/packages/actions/src/contracts.ts) and
[jump resolver](../../src/Helm/ShipLink/Actions/Jump/Resolver.php).
Use the [route states](../../docs/design/starmap-edges.md) and
[system scan rules](../../docs/system-scanning.md) to keep the scene consistent
with the rest of Helm. Leave cancellation semantics and scan balance to their
own design work.
