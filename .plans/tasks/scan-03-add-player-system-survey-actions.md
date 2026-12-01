---
status: draft
area: exploration
priority: p2
depends_on:
    - scan-02-model-seeded-system-discovery-state
---

# Add player system survey actions

## Problem

The survey action type and sensor survey modifiers exist, but players cannot yet
run a production system scan that reveals private discoveries. Requiring a map
before scanning would delay the useful gameplay loop.

## Proposed solution

Allow a ship at a system to start a timed survey through the existing ship action
lifecycle. Use the discovery catalog and selection rule defined in scan-01.
Determine a small initial timing and power model using sensor survey capabilities,
including ACU's intended in-system role. Keep these rules separate from route-scan
range and exponential power scaling unless a deliberate design decision adopts
them. Do not introduce another scheduler or require the full route-scan machinery.

At resolution, consider candidates this player does not already know and that
remain available. Persist only the selected discoveries. Recheck ship position,
resources, and shared availability when resolving the action. A scan that finds
nothing has a normal, understandable outcome rather than a technical error.

Scans do not reserve objects. Concurrent scans by different players may reveal
the same object. Deduplicate concurrent or retried discoveries for the same
player. If consumption wins the race before a discovery's final availability
check, do not reveal that candidate as available. An observation committed just
before exhaustion remains valid history without guaranteeing later extraction.

Use the existing params, private runtime state, and public result boundaries.
Keep bookkeeping small, make action retries safe, and expose useful progress and
results through existing REST, abilities, ship-log cards, and broadcast delivery.
Update the ability descriptions and schemas alongside the player-facing action.
Do not infer new cancellation behavior from an existing control.

Verify concurrent scans, duplicate processing, no remaining candidates, power
exhaustion, and a candidate becoming exhausted while a scan is running.

Part of [system discoveries](../system-discoveries.md).
