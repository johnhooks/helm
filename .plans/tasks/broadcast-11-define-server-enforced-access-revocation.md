---
status: draft
area: dev
priority: p2
depends_on:
    - broadcast-07-integrate-pusher-publishing-and-authorization
---

# Define server enforced access revocation

## Problem

Private-channel signatures authorize a socket when it subscribes. They do not
expire an existing subscription when a WordPress session ends, an account is
banned, or ship ownership changes. The standard Helm client disconnects after
REST rejects access, but a custom client can ignore that behavior and keep
receiving an already-authorized channel.

The installed Reverb 1.14.0 has a user-termination HTTP route, but its Pusher event
handler does not implement `pusher:signin`. Do not assume that calling the Pusher
SDK's user-authentication or termination methods provides an end-to-end supported
revocation path. Presence identity is a different protocol flow.

## Proposed solution

Define the required revocation guarantees before adding ownership transfer,
moderation, or permission changes that rely on immediate loss of live access.
Choose a supported server-enforced mechanism, such as versioned recipient/session
channels or a relay-supported termination integration. Keep WordPress responsible
for identity and permissions, and keep game state out of the relay.

Cover logout in one session versus all sessions, account removal, banning, owner
changes, reconnects, and attempts to reuse old authorization on a custom client.
Ensure obsolete sockets cannot receive future protected events after the defined
revocation point. Retain Heartbeat-only operation and document the guarantee.

References:

-   [Pusher private-channel authorization](https://pusher.com/docs/channels/server_api/authorizing-users/)
-   [Pusher connection termination requirements](https://pusher.com/docs/channels/server_api/terminating-user-connections/)
-   [Installed Reverb event handler](https://github.com/laravel/reverb/blob/v1.14.0/src/Protocols/Pusher/EventHandler.php)
