---
status: done
area: testing
priority: p1
depends_on:
    - broadcast-06-create-helm-reverb-relay
    - broadcast-07-integrate-pusher-publishing-and-authorization
    - broadcast-08-add-echo-delivery-and-recovery
---

# Verify WebSocket transport selection and operation

## Problem

A successful socket connection alone does not establish reliable event delivery.
The optional setup must preserve the WordPress-only experience and recover when
the browser, publisher, or relay loses connectivity independently.

## Proposed solution

Verify a real committed ship update from WordPress through the separate
`helm-reverb` service into the existing browser stores. Confirm it arrives
without waiting for the next Heartbeat and that another user cannot subscribe
to the ship channel.

Exercise no relay configuration, relay startup failure, relay restart, browser
disconnect, tab resume, authorization failure, and publisher failure while the
browser remains connected. Verify catch-up, duplicate handling, and exclusive transport selection
without missed state or changes to gameplay processing. Keep expired-history recovery with `broadcast-04`; retention is not enabled.

Document local startup, public and internal addresses, credentials, allowed
origins, TLS proxying, process supervision, transport diagnostics, and how to
disable WebSockets. Explain that Reverb improves notification latency and does
not change the action processor's schedule or scan checkpoint timing.

Part of the [WebSocket broadcasting milestone](../websocket-broadcasting.md).

## Verification

Verified the local WordPress publisher, owner-authenticated Echo subscription,
and Reverb HTTPS/WSS delivery together. Republished the existing running scan
snapshot and observed its action store update with zero REST fetches. Restarted
the relay, published during the outage, and verified catch-up and WebSocket
recovery. The initial implementation used Heartbeat fallback; the accepted design
now selects one transport from configuration with no runtime fallback. Automated
tests verify that disconnect, subscription, and replay failures never start
Heartbeat, and that installations without configuration register only Heartbeat. A deliberately unpublished outbox record was
also recovered on focus while the socket stayed connected. No game action was
created or modified for these delivery checks.

Automated tests cover unconfigured operation, denied subscriptions, publisher
failure, reconnect recovery, periodic reconciliation, oversized hints, duplicate
and stale snapshots, and failed application retry. PHP and JavaScript suites,
static analysis, lint, and production builds pass. Deployment configuration is
documented in `docs/dev/broadcasting.md` and the relay's README and `deploy/`;
production hosting has not been provisioned. Outbox retention and expired-cursor
recovery remain separate work in `broadcast-04`.

## Deployment review

Verified private HTTP publishing with public TLS browser settings, production-only
prefixed dependencies, and actual HTTPS publication from that dependency set.
Added separate browser scheme configuration, bounded shutdown publication, full
request-size checks, subscription retry, and disconnect on revoked ownership.
Production configuration examples cover shared web/cron credentials, relay
origins, proxying, process supervision, timeouts, and real server cron. Local
Lando overrides are excluded from version control and release packaging.

The review passes 936 PHP tests, 1,155 JavaScript tests, static analysis, lint,
and the production build. The real relay protocol checks also pass. Production
hostnames, credentials, hosting configuration, and deployment remain operator
inputs; the production host has not been provisioned by this milestone.

## Deep API review

The actual WordPress HTTP endpoint rejects anonymous calls and cookies without a
nonce with 401, invalid nonces with 403, invalid sockets with 400, and unauthorized
channels with 403. A valid cookie and nonce returned a signature that successfully
authorized a real WebSocket subscription and received a committed canonical action
broadcast. Revoking the isolated session made its HTTP authorization fail.

Reverb rejects unsigned, wrongly signed, tampered, and expired HTTP publications,
forged private subscriptions, invalid origins, and client events. Fixed the MySQL
transaction guard, session rejection handling, and stalled recovery requests.
Savepoint probe behavior was verified on MySQL 5.7.44 and 8.4.9.

The deep review also reproduced REST/push ordering and stale full-model snapshot
races. These remain open in `broadcast-10` and `broadcast-12`; server-enforced
revocation requires a supported design in `broadcast-11`. Core protocol delivery
is implemented, but these findings prevent claiming full snapshot convergence or
server-enforced revocation. The green regular suite does not resolve those known
reproductions.
