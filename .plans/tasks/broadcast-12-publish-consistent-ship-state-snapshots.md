---
status: draft
area: dev
priority: p1
depends_on:
    - broadcast-02-publish-ship-events
---

# Publish consistent ship state snapshots

## Problem

Ship-state repository updates persist only dirty fields, while `ShipStateUpdated`
serializes the entire in-memory model. Another request can change a field after
the model was loaded. The later dirty-field update preserves that concurrent
change in the database, but the full broadcast still contains its old value.
A newer event can therefore regress the browser even when event IDs are ordered.

The deep review reproduced this with two loaded models. One changed power mode;
the other changed hull integrity and was serialized afterward. The database kept
the new mode, but the full broadcast contained the original mode. All writes and
reads used the real repository in an isolated WordPress test transaction.

## Proposed solution

Build full operational snapshots from a consistent authoritative row within the
write transaction. Hold appropriate row locking through outbox append and commit,
including no-op state updates, so another writer cannot invalidate the snapshot
or the channel ordering assumptions. Keep the generic broadcaster independent of
ship storage details and preserve the small canonical resource shape.

Audit action creation, phase resolution, failure, cancellation, and ship PATCH
producers. Do not change scan math, power-mode timing rules, or gameplay semantics
as part of this snapshot correction. Add a permanent interleaving regression test
that expects the broadcast and stored row to agree on unchanged concurrent fields.
Coordinate the snapshot revision contract with `broadcast-10`.
