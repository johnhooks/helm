---
status: done
area: dev
priority: p1
---

# Create the Helm Reverb relay

## Problem

Helm has no dedicated WebSocket service. Heartbeat delays delivery of changes
that the Origin has already processed. A relay needs its own runtime and
deployment without moving gameplay or player identity out of WordPress.

## Proposed solution

Create a separate sibling project named `helm-reverb` from a fresh current
Laravel scaffold with the latest stable Reverb and a supported PHP runtime. Use
the standard Lando PHP 8.5 image as approved, rather than building a custom PHP
8.6 image. Verify dependency and runtime support, retain the resolved lockfile, and report any compatibility
constraint rather than silently selecting older versions. Provide local startup
and production deployment configuration for the long-running process, WebSocket
proxying, TLS, and allowed
browser origins. Document the public browser address separately from the HTTP
publishing address used by WordPress, since these may differ locally or behind a
proxy.

Configure a dedicated Helm application ID, key, and secret. Keep real credentials
out of source control. The relay must accept Pusher-compatible HTTP publication
and deliver events to authorized browser subscriptions. It does not own game
state, user accounts, or WordPress channel authorization.

Use the inspected `../solid-reverb` clone as a service configuration reference.
It contains a mostly standard Laravel application, a small `reverb:secrets`
command, and local/deployment configuration. Its Laravel 11, Reverb 1.4.5, PHP 8.2,
and frontend build dependency pins are not the target versions for this project.
Keep Helm-specific integration in Helm and use `sync-saas` as a connection
configuration reference. Begin with one relay process; Redis scaling and a
deployment management UI are not requirements. Do not carry over database,
Redis, frontend build, or custom command dependencies unless the new relay setup
actually needs them.

Verify HTTP publication and a private-channel subscription with the chosen local
hostnames and certificate setup before considering the relay integration ready.

## Implementation

Created `../helm-reverb` with Laravel 13.44.1, Reverb 1.14.0, and Pusher PHP 7.3.0.
The standard Lando PHP image runs PHP 8.5.12 at `helm-reverb.lndo.site`. No custom
image build, database, Redis service, or frontend build is needed.

Generated local credentials are ignored by Git and preserved by setup. Browser
origins are configurable, client-originated events are disabled, and channel
authorization remains in WordPress. Deployment examples cover native PHP with
systemd and an Apache TLS reverse proxy for InterWorx.

Verified HTTPS health checks, WSS private subscription and PHP SDK delivery,
rejection of unknown origins and forged signatures, Laravel tests, and restart
behavior. Helm publishing and Echo integration remain separate tasks.

Part of the [WebSocket broadcasting milestone](../websocket-broadcasting.md).
