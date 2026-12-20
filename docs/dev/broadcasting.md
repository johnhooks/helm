# Broadcasting

Helm persists canonical ship events in a durable outbox. Without WebSocket
configuration, WordPress Heartbeat delivers those events. Configured installations
use Pusher-compatible publishing and Laravel Echo subscriptions through the separate
`helm-reverb` service, with no Heartbeat fallback. WordPress owns game state and
channel authorization; the relay has no game models or player accounts.

Publishing and subscriptions are integrated directly into Helm. Shove and
`../sync-saas` supplied implementation references. See the
[WebSocket milestone](../../.plans/websocket-broadcasting.md).

## Goals

-   Keep game code transport-agnostic. Game systems publish events, not Heartbeat
    responses or WebSocket messages.
-   Support WordPress-only delivery first through Heartbeat polling.
-   Preserve a path to Laravel Reverb without rewriting event producers or frontend
    event handlers.
-   Broadcast small, canonical snapshots when that is useful.
-   Broadcast pull hints when data is heavy, embedded, relational, or better loaded
    through existing REST endpoints.
-   Keep the client cursor tied to successfully applied broadcast events, not to the
    latest server time.

## Shape

Broadcasting has four concepts:

| Concept    | Purpose                                                      |
| ---------- | ------------------------------------------------------------ |
| Channel    | Who may receive the event. Example: `private-ship.{shipId}`. |
| Event type | What happened. Example: `ship.action.updated`.               |
| Payload    | A snapshot, patch, or pull hint.                             |
| Cursor     | A durable ordered position in the broadcast stream.          |

Heartbeat and Reverb should deliver the same logical event shape. Only the transport
changes.

```json
{
	"id": 991,
	"channel": "private-ship.45",
	"type": "ship.action.updated",
	"payload": {
		"action": {
			"id": 123,
			"ship_post_id": 45,
			"type": "jump",
			"status": "partial"
		}
	}
}
```

## Payload strategies

### Snapshot

Use a snapshot when the changed data is small, self-contained, canonical, and
already in a shape the client store can receive.

Good candidates:

-   `ship.action.updated` with the full ship action record.
-   `ship.state.updated` with operational fields from the ship state table.

A ship state snapshot should describe the operational state owned by the ship state
table, such as node, power timestamps, hull integrity, power mode, and current
action id. It should not pretend to be the full REST ship resource if that endpoint
also includes cargo, embedded systems, or other related data.

### Patch

Use a patch when only a few fields changed and the patch contract is obvious.

Example:

```json
{
	"strategy": "patch",
	"ship_id": 45,
	"patch": {
		"node_id": 12,
		"current_action_id": null
	}
}
```

Patches should only target stores that have explicit patch receive actions. Avoid
implicit partial updates against full REST response types.

### Pull hint

Use a pull hint when the data is large, embedded, relational, derived, expensive, or
already has a canonical REST loading path.

Good candidates:

-   `ship.systems.changed`, fetch ship systems with product embeds.
-   `ship.cargo.changed`, fetch cargo or the full ship endpoint.
-   `navigation.discovery.changed`, fetch canonical user edges and nodes.
-   Future DSP or combat views where the payload could become large.

Example:

```json
{
	"strategy": "pull",
	"resources": [{ "type": "ship.systems", "ship_id": 45 }]
}
```

## WordPress Heartbeat transport

WordPress Heartbeat is the default polling adapter over the broadcast stream.
Requests and responses use the `helm_broadcast` key.

Client request:

```json
{ "channels": { "private-ship.45": 990 } }
```

Server response:

```json
{
	"channels": {
		"private-ship.45": {
			"cursor": 991,
			"has_more": false,
			"events": [
				{
					"id": 991,
					"channel": "private-ship.45",
					"type": "ship.action.updated",
					"payload": { "action": {} }
				}
			]
		}
	}
}
```

If there are no events after the supplied cursor, return an empty `events` list. The
client should not treat server time as a broadcast cursor.

The client should advance its stored cursor only after it has successfully applied
all returned events. If applying an event requires a REST fetch and that fetch
fails, the old cursor remains so the next heartbeat can retry.

## WebSocket transport

The WebSocket transport delivers the same events through Laravel Reverb.

```mermaid
flowchart LR
    WP[WordPress Origin] -->|broadcast HTTP| Reverb[Laravel Reverb]
    Reverb -->|WebSocket| Client[Bridge client]
    WP -->|REST catch-up| Client
```

The Pusher PHP SDK publishes `helm.broadcast` to `private-ship.{shipId}`. Echo
receives the event through a shared `@helm/live` dispatcher and injects action and
ship state snapshots directly into their WordPress data stores. Private runtime
action state is excluded by the existing canonical resource serializers. New route
discoveries still fetch the affected edges through the existing navigation
reconciler. Fulfilled jumps invalidate the full ship resource. Pusher HTTP request
bodies larger than 8,000 bytes publish `helm.broadcast.available` instead; the
browser retrieves those events from the outbox.

Queued event IDs are reread at WordPress shutdown, after game transactions have
committed. Rolled-back rows are skipped; an active outer transaction prevents
publication. Relay requests have a one-second connection timeout and two-second
request timeout by default. The total publication budget is five seconds, checked
before each request; an in-flight request may finish after that budget. Stop after
the first remote failure. Deferred and failed events remain available for replay.
These timings are configurable for the deployment. Publication failures are logged
without failing gameplay or deleting replay records. An outage never repeats a game
action.

`POST /helm/v1/broadcast/auth` accepts `socket_id` and `channel_name`, authenticates
with the WordPress REST nonce, and signs subscriptions only for the current ship
owner. Unknown channels are denied. `POST /helm/v1/broadcast/events` accepts the
same `channels` cursor map as Heartbeat, with the same ownership checks and
16-channel limit. Replay returns at most 100 events per channel; `has_more` requests
another page. A null cursor initializes at the current channel tail. Bridge and
Settings read that cursor before preloading ship state so updates during page load
are eligible for replay. An empty channel starts at zero. If that initial database
read fails, WordPress stops the page with HTTP 503 and asks the pilot to reload. A
replay failure on an open page preserves the last successfully applied cursor.

Subscribe before fetching catch-up events on every connection. Socket delivery
updates stores immediately but does not advance the replay cursor, because an
earlier event may have been missed. A shared queue serializes socket and HTTP
application. Event IDs per resource reject duplicate and older snapshots while
allowing missed updates to other actions. Replay cursors advance only after
successful application and never move backward.

Transport selection happens once at page startup. With WebSocket configuration, Helm
registers only Echo delivery and REST catch-up. Without that configuration, Helm
registers only its Heartbeat adapter. Connection, subscription, and catch-up
failures never switch transports. WordPress Heartbeat remains available to other
consumers, but carries no Helm payload on configured WebSocket installations.

Client connection and authorization live in `websocket/client.ts`; paginated REST
replay and request cancellation live in `websocket/replay.ts`. Both transports use
neutral event-store methods (`receiveEventBatch`, `receiveBroadcast`, and
`receiveActions`) rather than invoking each other's APIs. `getTransport()` reports
the configured transport, not current connection health.

Recovery HTTP requests are bounded to ten seconds, including WordPress nonce-refresh
middleware; disposal aborts an in-flight request. WordPress HTTP 401/403 responses
disconnect the standard client. Echo/Pusher reconnect the socket, and catch-up runs
after subscription succeeds. Failed subscription authorization is retried every 60
seconds while the socket is connected. REST catch-up also runs every 60 seconds
while subscribed to cover server-side publication failures. Focus and tab-resume
triggers share a 500 ms trailing debounce; hiding the tab or disposing the transport
cancels the pending request. Subscription catch-up remains immediate and cancels a
redundant pending resume. While the relay is unavailable, live updates wait for
reconnection; the client does not start Heartbeat polling. WebSockets improve
delivery latency; they do not change scan cycles or the action processor schedule.
Outbox retention and expired-cursor recovery remain tracked in `broadcast-04`.

## Configuration and local operation

Set these PHP constants before Helm loads, typically in `wp-config.php`. Environment
variables with the same names also work; constants take precedence. Leave
configuration absent for Heartbeat-only delivery.

```php
define('HELM_REVERB_APP_ID', 'relay-app-id');
define('HELM_REVERB_APP_KEY', 'relay-public-key');
define('HELM_REVERB_APP_SECRET', 'relay-secret');
define('HELM_REVERB_HOST', 'helm-reverb.lndo.site');
define('HELM_REVERB_PORT', 443);
define('HELM_REVERB_SCHEME', 'https');
```

Values must match the relay's `REVERB_APP_*` credentials. Only the public key,
browser host, port, and TLS flag are exposed in `window.helm.settings.reverb`.
`HELM_REVERB_BROWSER_HOST` and `HELM_REVERB_BROWSER_PORT` override the publishing
address when browsers and WordPress use different network paths.
`HELM_REVERB_BROWSER_SCHEME` independently selects `https` / `http` for browser
connections; it defaults to the publishing scheme. This permits private HTTP
publishing on port 8080 and public WSS through a TLS proxy on port 443.
`HELM_REVERB_CA_BUNDLE` optionally supplies a trusted CA file for the PHP publisher;
TLS verification stays enabled. Set `HELM_REVERB_ENABLED` to `false` to disable
WebSockets without removing credentials.

The [production PHP example](examples/helm-reverb.php) covers the common private
HTTP / public TLS deployment. Store the real version outside the public document
root and include it from `wp-config.php`, or supply the equivalent environment
variables to **both PHP-FPM/Apache and WP-CLI cron**. WordPress does not load a
Laravel-style `.env` automatically. PHP-FPM may clear inherited environment
variables, and cron starts with a minimal environment. A shared PHP include avoids
configuring only the website while leaving background publishers disabled.

| Setting                               | Default                                                  | Purpose                                                                |
| ------------------------------------- | -------------------------------------------------------- | ---------------------------------------------------------------------- |
| `HELM_REVERB_ENABLED`                 | `true`                                                   | Allow the optional transport; complete credentials are still required. |
| `HELM_REVERB_APP_ID`                  | empty                                                    | Relay application ID; server only.                                     |
| `HELM_REVERB_APP_KEY`                 | empty                                                    | Public application key.                                                |
| `HELM_REVERB_APP_SECRET`              | empty                                                    | Shared signing secret; server only.                                    |
| `HELM_REVERB_HOST`                    | empty                                                    | Publishing hostname or IP, without a URL scheme.                       |
| `HELM_REVERB_PORT`                    | `443` / `80`                                             | Publishing port, based on scheme.                                      |
| `HELM_REVERB_SCHEME`                  | `https`                                                  | Publishing `https` or `http`.                                          |
| `HELM_REVERB_BROWSER_HOST`            | publishing host                                          | Public browser hostname.                                               |
| `HELM_REVERB_BROWSER_SCHEME`          | publishing scheme                                        | Browser `https` for WSS, or `http` for WS.                             |
| `HELM_REVERB_BROWSER_PORT`            | publishing port if schemes match; otherwise `443` / `80` | Public WebSocket port.                                                 |
| `HELM_REVERB_CA_BUNDLE`               | system CA trust                                          | Optional absolute path to the publishing CA bundle.                    |
| `HELM_REVERB_CONNECT_TIMEOUT_SECONDS` | `1`                                                      | Maximum connection setup time.                                         |
| `HELM_REVERB_TIMEOUT_SECONDS`         | `2`                                                      | Maximum duration of one publishing request.                            |
| `HELM_REVERB_PUBLISH_BUDGET_SECONDS`  | `5`                                                      | Stop starting new publications after this much shutdown time.          |

Invalid schemes or ports disable the optional transport. Nonpositive or invalid
timeouts use their defaults, so `0` cannot accidentally create an unbounded request.
Leave browser overrides unset when both endpoints use the same address.

WordPress and Reverb credentials must match. The relay's allowed origins must
include the actual Helm browser hostname. Keep client-originated relay events
disabled. Expose `/app/`, `/apps/`, and `/up` through the relay's root-host proxy;
URL subpath deployments are not configured by this integration. If a Content
Security Policy is present, its `connect-src` must allow the public WSS address.

Configure the WP-CLI ship worker and general cron separately as described in
[background jobs](../getting-started.md#background-jobs). Reverb does not run the
game scheduler. Configure log ownership and rotation on the host: `HELM_LOG_DIR`
selects Helm's log directory, `HELM_LOG_LEVEL` defaults to `warning`, and
`HELM_LOG_BUFFER_SIZE` defaults to `200`. These variables must also be present for
background PHP if used. The local cron wrapper's debug logging and paths are
specific to Lando; do not install that wrapper unchanged on a production host.

Start `../helm-reverb` with `lando start`. Its HTTPS health endpoint is
`https://helm-reverb.lndo.site/up`. The local Helm installation loads credentials
from ignored `tmp/helm-reverb.local.php`, and uses an ignored copy of the Lando CA
under `tmp/certs/`. The relay must allow the browser's origin hostname
`helm.lndo.site` through `REVERB_ALLOWED_ORIGINS`. Keep client events disabled.

Inspect `wp.data.select('helm/live').getTransport()` for `websocket` or `heartbeat`,
and `getChannelCursor('private-ship.4068')` for replay progress. Publication
failures are logged as `broadcast.publish_failed`, and exhausted publication budgets
as `broadcast.publish_deferred`; browser delivery and recovery failures use
`live.websocket.*`.

Production needs a supervised `php artisan reverb:start` process behind a TLS
reverse proxy that forwards WebSocket upgrades on `/app/` and signed HTTP publishing
on `/apps/`. The relay README and `deploy/` examples cover native systemd and Apache
hosting, including InterWorx requirements. No public relay secret, game database,
queue worker, or Redis is required for one relay instance.

## Deep protocol review

The integration uses Pusher's signed HTTP publishing and private-channel
subscription authorization. WordPress REST cookie authentication and the `wp_rest`
nonce are handled by WordPress through `@wordpress/api-fetch`; a second custom nonce
check in the controller is unnecessary. Channel ownership remains an explicit
endpoint permission check. Echo's leading-dot event names preserve the literal
`helm.broadcast` name, without Laravel's default event namespace. The relay's
allowed-origin check supplements authorization and does not replace it.

Publication checks active transactions before reading the outbox. MariaDB exposes
`@@in_transaction`; MySQL does not. The transaction helper uses a temporary
savepoint probe on MySQL, which does not commit an outer transaction. Failed
detection skips immediate publication and logs the failure rather than assuming that
the data is committed. Helm tables must use InnoDB for transactional writes and
outbox rollback to be atomic.

Three boundaries remain open after the deep review:

-   **Canonical REST ordering:** live/replay deduplication does not protect against
    an older normal REST resolver overwriting a newer push. The action-list and
    ship-state reducer races were reproduced. Track the common snapshot revision
    contract in
    [broadcast-10](../../.plans/tasks/broadcast-10-order-rest-and-live-snapshots.md).
-   **Server snapshot consistency:** dirty-field writes merge concurrent changes in
    the database, but serializing an older full model can still broadcast stale
    unchanged fields. This was reproduced with power-mode and hull updates. Track
    authoritative snapshot construction in
    [broadcast-12](../../.plans/tasks/broadcast-12-publish-consistent-ship-state-snapshots.md).
-   **Server-enforced revocation:** authorization is checked when a socket joins. A
    normal browser disconnects after a permission failure; this is cooperative
    behavior and cannot revoke a custom client's subscription. The installed Reverb
    event handler does not support Pusher user sign-in, so its termination route
    alone does not solve this. Track the required design in
    [broadcast-11](../../.plans/tasks/broadcast-11-define-server-enforced-access-revocation.md).

Protocol checks cover signed HTTP publishing, missing and forged signatures, body
tampering, expired timestamps, rejected origins, forged private-channel signatures,
disabled client events, and successful SDK delivery. These verify the APIs used by
Helm, not every capability exposed by hosted Pusher.

References: [Reverb](https://laravel.com/framework/docs/reverb),
[Pusher private authorization](https://pusher.com/docs/channels/server_api/authorizing-users/),
[WordPress REST authentication](https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/).

## Channel direction

Initial channels can stay ship-scoped because Helm currently assumes one ship per
logged-in user.

-   `private-ship.{shipId}` for ship state and action updates.
-   `private-ship.{shipId}.navigation` if navigation updates need separation later.
-   `private-node.{nodeId}` or `private-system.{nodeId}` for future local-space
    awareness.

Every channel is private. Authorization should be based on WordPress login, ship
ownership, location, and later crew or fleet permissions.

## Relationship to ship action broadcasting

`docs/dev/ship-action-broadcasting.md` describes the narrower ship action case. This
document is the broader architecture direction. Ship actions remain a good snapshot
event because a ship action record is small and self-contained. Other domains may
choose snapshots, patches, or pull hints depending on the resource.
