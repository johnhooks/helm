---
status: done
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

## Verification

On `ad5be63`, two pilots at 60× split 15 ore into 10 and 5. REST and authenticated
MCP reported zero wait while the worker was stopped. Both Bridge tabs caught up
after reconnect. Two 288-game-second jumps finished 1.22 and 1.17 real seconds after
their deadlines. Median poll intervals were 1.37 seconds under load with a
one-second sleep and 5.23 seconds idle with the default five-second sleep. Five
pilots then completed 100 rounds at 3600×, making 1,422 MCP calls and submitting 154
orders. All three cancellation conflicts cleared the next round. Restored 1× and
default polling. Controlled tests verified real retry and publication delays. All
1,229 plugin tests, 1,408 JS tests, 59 browser checks, lint, static checks and build
passed.
