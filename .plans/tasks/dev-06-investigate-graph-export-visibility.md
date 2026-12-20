---
status: draft
area: simulation
priority: p2
---

# Investigate node visibility in graph exports

## Problem

`wp helm export graph` writes the node type but omits visibility.
`Simulation::seedGraph()` uses the type defaults, so an explicitly hidden system can
become public in the simulator. This can make a simulation pass with knowledge a
pilot would lack on the Origin.

## Proposed solution

Round-trip a hidden system and a public waypoint alongside ordinary nodes. Compare
what a new pilot sees in the simulation and on the Origin. Recommend how the graph
fixture should preserve visibility independently of node type while keeping each
pilot's discoveries out of shared data.
