---
status: draft
area: dev
priority: p2
---

# Keep ship state and fitted systems in sync

## Problem

A refit sends `ship.state.updated` with `loadout_changed`. The browser then fetches
fitted systems again. An earlier REST read can arrive after a newer change. Systems
can also show stale core life between legs of a jump.

Ship `updated_at` can stay unchanged when a swap only moves inventory rows. Power
changes can advance it without a refit, and two writes can share a second. The
current loadout revision hash detects conflicts but cannot order snapshots. It also
includes cargo and operational state.

## Proposed solution

Start with lightweight change notifications on the private ship channel. Identify
the ship and which data changed. Let the WordPress store combine those changes per
ship and refresh once after a short quiet period using a trailing-edge debounce.
Bound the wait during sustained activity.

Read current data from Origin regardless of event order or timestamp. A power change
needs ship state. A refit also affects fitted systems, loadout and cargo. Preserve
all affected resources across a burst, even when the last event mentions only power.
Refresh active data and mark inactive views stale until their next read.

If a change arrives during a read, discard the superseded result and schedule one
follow-up read. Guard against late responses from earlier requests, including those
started before a successful local swap. Preserve a valid preview and the existing
revision check before a swap. Use replay to recover missed notifications after
reconnecting.

## Alternative

If the extra REST requests or delay prove costly, consider a private
`ship.systems.updated` event with a complete fitted snapshot. Advance a per-ship
`systems_version` atomically on each committed change to fitted hardware or its
condition. Return it in REST, preloads, swap responses and events so the store can
ignore older or duplicate snapshots.

## Verification

Verify that a burst triggers one refresh per affected resource and that a change
during a read triggers one follow-up. Cover same-second swaps, delayed REST results,
duplicate or reordered events, reconnects, core wear between jump legs and changes
from another tab. Coordinate with
[record ordering](broadcast-10-order-rest-and-live-snapshots.md) and
[consistent state snapshots](broadcast-12-publish-consistent-ship-state-snapshots.md).
