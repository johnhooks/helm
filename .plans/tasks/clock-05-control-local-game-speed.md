---
status: done
area: dev
priority: p2
depends_on:
    - clock-04-synchronize-bridge-game-time
---

# Control local game speed through WP-CLI

## Problem

Testing a long order should not require editing configuration, resetting the world
or changing the host clock.

## Proposed solution

Add `wp helm clock status` and `wp helm clock speed <factor>` for local testing.
Report both times and the active speed. Restrict mutation to development and local
environments. Apply changes to the whole Origin, including offline pilots. Preserve
the current game instant, reject invalid input clearly and remind the operator to
reload any open tabs.

Verify 1× and 60× across separate CLI invocations and a worker restart. Returning to
1× keeps accrued progress. Keep player commands, MCP, browser settings and the
detached simulator free of speed controls.

## Verification

10 CLI and clock tests passed. Fresh readers report five minutes of gameplay after
five real seconds at 60×. The operator command checks the WordPress environment
before mutation and accepts 1–3600×. Separate live invocations and worker restart
follow in CLOCK-06.
