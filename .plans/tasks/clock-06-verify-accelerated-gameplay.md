---
status: draft
area: testing
priority: p2
depends_on:
    - clock-05-control-local-game-speed
---

# Verify accelerated gameplay across clients

## Problem

An isolated simulation cannot prove that two browsers, a worker and an external
client agree about a live order.

## Proposed solution

Run the [milestone flight](../game-clock.md#acceptance) with two local pilots. Set
60× once before the flight. Start a scan, finish a jump and compete for a shared
resource through the real game. Compare the Bridge, REST and MCP with persisted
results. Check that missing an update and restarting the worker preserve progress.
Use controlled fixtures to prove retry intervals and public log delays remain real
even at high speed.

Record normal and accelerated evidence, the tested revision and observed worker lag.
Document the controls and how to restore 1×. Verify the normal test suite and the
detached simulator without a live speed override.
