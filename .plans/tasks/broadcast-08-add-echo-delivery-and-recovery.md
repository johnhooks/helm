---
status: done
area: ui
priority: p1
depends_on:
    - broadcast-03-poll-events-with-heartbeat
    - broadcast-07-integrate-pusher-publishing-and-authorization
---

# Add Echo delivery and recovery

## Problem

The live client currently registers only Heartbeat delivery. Adding a socket
listener without shared event application and catch-up could produce duplicate
updates, skip events during reconnects, or leave a connected browser stale after
a server-side publication failure.

## Proposed solution

Add an optional Laravel Echo transport to `@helm/live`, using the latest stable
compatible Echo and Pusher JS releases rather than the reference projects' version
pins. Authorize subscriptions through Helm's WordPress endpoint. Reuse the existing event
envelope and frontend stores through a common event-application path. Avoid a
second set of ship update handlers or a dependency on Shove's JavaScript API.

Provide authorized HTTP catch-up over the existing durable event stream. Keep
cursor advancement tied to successfully applied events, and coordinate replay
with live subscriptions so duplicates, delayed events, and subscription races
cannot regress state or skip unseen updates. Do not advance a replay cursor
merely because a newer event arrived over a socket.

Choose the transport once from configuration. Use Heartbeat only when WebSocket
configuration is absent. A configured installation uses Echo and REST catch-up,
with no Heartbeat fallback on connection, subscription, or replay errors. Retain
periodic reconciliation while subscribed to detect missed server publications,
and catch up after tab resume and reconnect. Preserve WordPress Heartbeat for
other consumers without registering Helm's polling adapter.
Coordinate with `broadcast-04` for expired replay history and canonical reloads.
Keep existing REST action submission and initial resource loading unchanged.
Verify replay ordering, duplicate delivery, failed event application, and
exclusive transport selection with controlled tests.

Part of the [WebSocket broadcasting milestone](../websocket-broadcasting.md).

## Implementation

Echo and Pusher JS feed canonical snapshots into the existing action and ship
stores without a routine fetch. Shared serialized application rejects stale and
duplicate resource updates. HTTP replay retains its own monotonic cursor and
paginates through missed events. Reconnect, focus, tab resume, and 60-second
reconciliation recover missed publications. Transport selection is fixed at page
startup: Heartbeat without configuration, otherwise WebSockets with REST catch-up.
Connection or replay failures never enable Helm Heartbeat. Client setup and replay
have separate helpers; store application uses transport-neutral method names.
