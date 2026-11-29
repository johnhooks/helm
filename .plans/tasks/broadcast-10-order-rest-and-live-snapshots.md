---
status: draft
area: dev
priority: p2
depends_on:
    - broadcast-08-add-echo-delivery-and-recovery
---

# Add record versions for snapshot ordering

## Problem

The live dispatcher serializes WebSocket and replay events and deduplicates their
resource versions, but ordinary REST resolvers write directly into the action
and ship stores. A response captured before a push can arrive afterward and
overwrite the newer data. An initial action-list response can also remove a new
pushed action from the visible query while leaving its record in `byId`.
Subsequent replay may skip that pushed event because it was already applied.

The deep integration review reproduced all three cases with the real reducers:
older `FETCH_ACTIONS_FINISHED` after `RECEIVE_ACTIONS`, an empty initial list
after a new pushed action, and older `FETCH_SHIP_FINISHED` after
`RECEIVE_SHIP_STATE`. No game mutation or timing assumptions were required.

## Proposed solution

Add a `version` column to `helm_ship_actions` and `helm_ship_state`. Initialize
existing and new records consistently, and increment the version atomically with
each persisted change. No-op writes should not advance it. Concurrent writers
must not assign the same next version or overwrite a version read earlier.

Return the persisted record version in both REST and broadcast snapshots. Keep
it as record metadata, outside action params, runtime state, and results. Keep
`updated_at` for timestamps and broadcast event IDs for delivery and replay;
neither replaces the per-record version.

Apply version comparisons before inserting snapshots into client stores. Accept
newer versions and ignore older or duplicate snapshots across initial loads and
preloads, individual reads, pagination, create and patch responses, replay, and
live delivery. Preserve newly pushed records when an older list response finishes.
Continue required navigation reconciliation even when a snapshot is ignored.

Coordinate with `broadcast-12` so versions describe an authoritative merged row,
rather than a newer version attached to an older in-memory model. Record versions
solve ordering, while consistent snapshot construction remains separate work.
Coordinate canonical reload ordering with `broadcast-04`.

Add deterministic delayed-response and concurrent-write tests covering same-second
updates, stale model writes, duplicate delivery, REST preloads, pagination, ship
patches, and replay after an overwrite attempt.

This is deferred backlog work. Do not implement version columns or client guards
as part of the current WebSocket integration cleanup.
