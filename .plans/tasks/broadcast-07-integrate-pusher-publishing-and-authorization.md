---
status: done
area: dev
priority: p1
depends_on:
    - broadcast-01-add-event-outbox
    - broadcast-06-create-helm-reverb-relay
---

# Integrate Pusher publishing and authorization

## Problem

Helm persists broadcast events but only delivers them through Heartbeat. A Reverb
connection also needs channel authorization tied to WordPress users and ship
ownership. Shove contains useful reference code, but Helm should not depend on a
separate plugin or introduce another public broadcasting framework.

## Proposed solution

Integrate the latest stable compatible Pusher PHP SDK directly into Helm with
optional server-side relay configuration. Preserve the existing channel names, event records, and payload
contracts. Keep the durable outbox as the recovery source even when immediate
publication succeeds.

Use Shove as an integration reference without copying its dependency pins. Verify
the selected SDK against Helm's PHP runtime and the current Reverb HTTP API.

Publish only committed events. Current domain dispatch can occur inside a game
transaction, so adding a remote call directly to that dispatch is insufficient.
Ensure nested transactions and rollbacks cannot expose uncommitted updates.
Bound remote request time and isolate publication failures from gameplay. Failed
delivery must not fail or repeat the game action and must remain recoverable.

Add a WordPress-authenticated subscription authorization endpoint. Permit
`private-ship.{shipId}` only for an authorized ship owner and deny unknown Helm
channels by default. Keep the policy consistent with Heartbeat authorization.
Expose only the public key and browser connection settings to the frontend.

Verify ownership checks, rollback behavior, publication failure, and operation
without relay configuration. Do not add client-originated game mutations over
WebSockets.

Part of the [WebSocket broadcasting milestone](../websocket-broadcasting.md).

## Implementation

Helm owns the prefixed Pusher PHP SDK, optional constant/environment configuration,
owner-only REST authorization, and a shared authorized event stream. Shutdown
publication rereads committed rows and skips rollbacks or active transactions.
Timeouts and logging isolate relay failures from gameplay. Public browser
settings contain no application secret. PHP tests cover authorization, canonical
payloads, oversized hints, transaction guards, and failed publications.
