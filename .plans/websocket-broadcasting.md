# Add optional WebSocket broadcasting

Deliver committed ship action and ship state updates promptly through Reverb,
while keeping a WordPress-only installation functional through Heartbeat.

The broadcast outbox, ship events, and Heartbeat transport already exist in
`broadcast-01` through `broadcast-03`. This milestone adds transport and recovery,
without changing action processing or the game clock.

## Project boundaries

-   `helm` owns publishing through the Pusher PHP SDK, WordPress channel
    authorization, browser subscriptions through Echo, event application, and
    recovery. Integrate these directly rather than depending on Shove.
-   `helm-reverb` is a separate, minimal Laravel application running Reverb. It
    owns relay configuration and deployment, with no ship models, WordPress
    users, gameplay rules, or game database access.
-   Use `../shove` and `../sync-saas` as Helm integration references. The inspected
    `../solid-reverb` clone is a Laravel/Reverb application with a small credential
    generation command and local/deployment configuration. Its lockfile contains
    Laravel 11.0.0 and Reverb 1.4.5, and its Lando runtime uses PHP 8.2. Use its
    service layout as a reference, not its scaffold, lockfile, or version pins.

## Dependency policy

Start from a fresh current Laravel scaffold and use the latest stable releases
of Laravel, Reverb, the Pusher PHP SDK, Echo, and Pusher JS. Use PHP 8.5 with the
standard Lando images as approved. Laravel 13 requires PHP 8.3 or newer; PHP 8.6
is not a requirement and does not justify a custom local image build. Resolve the
compatible dependency set at implementation time, verify runtime and container
support, and commit lockfiles. Report any compatibility constraint rather than
silently inheriting older versions from the reference projects. Use stable
releases rather than development branches or prereleases.

The verified planning baseline on 2026-11-28 is
[Laravel 13.44.1](https://github.com/laravel/framework/releases/tag/v13.44.1),
[Reverb 1.14.0](https://github.com/laravel/reverb/releases/tag/v1.14.0),
[Pusher PHP 7.3.0](https://github.com/pusher/pusher-http-php/releases/tag/7.3.0),
[Echo 2.6.3](https://github.com/laravel/echo/releases/tag/v2.6.3), and
[Pusher JS 8.6.0](https://github.com/pusher/pusher-js/releases/tag/v8.6.0).
These versions are installed and verified locally. Helm publishes through the
Pusher PHP SDK and subscribes through Echo and Pusher JS; `../helm-reverb` runs
the separate relay. See `docs/dev/broadcasting.md` for configuration and recovery.

## Delivery sequence

1. [Create the relay project](tasks/broadcast-06-create-helm-reverb-relay.md).
2. [Integrate publishing and authorization](tasks/broadcast-07-integrate-pusher-publishing-and-authorization.md).
3. [Add Echo delivery and recovery](tasks/broadcast-08-add-echo-delivery-and-recovery.md).
4. [Verify transport selection and document operation](tasks/broadcast-09-verify-websocket-fallback-and-operation.md).

The existing [stale cursor task](tasks/broadcast-04-handle-stale-event-cursors.md)
also applies to WebSocket recovery. Coordinate its response contract rather than
creating a second stale-history policy. Retention and pruning are separate work;
if incremental replay is unavailable, reload canonical state before accepting a
new cursor.

## Completion criteria

-   A committed ship update reaches its authorized browser without waiting for a
    Heartbeat response, using the existing event envelope and stores.
-   Another player cannot subscribe to that ship's channel. Only public connection
    configuration reaches JavaScript; the application secret stays on servers.
-   Disconnects, sleeping tabs, failed publications, duplicates, and reconnects
    converge to canonical state without silently skipping events.
-   With no relay configured, Heartbeat delivers updates. With configuration,
    register only Echo and REST catch-up; failures never enable Helm Heartbeat.
    Preserve WordPress's other Heartbeat consumers and retain periodic REST
    reconciliation for missed publications while subscribed.
-   Relay failure cannot roll back gameplay or cause a completed action to run
    again. REST remains the path for commands, initial reads, and catch-up.
-   Local setup and deployment are documented and verified with both projects.

Start with `private-ship.{shipId}` and the existing ship events. Presence channels,
client whispers, socket-based game commands, and horizontal scaling are outside
this milestone.
