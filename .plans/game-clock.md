# Accelerate gameplay with a shared game clock

Set a local Origin to 60× before a playtest. An hour of gameplay takes one real
minute. Use the ordinary Bridge, abilities, ship queue and live updates for the
whole session. Every pilot experiences the same elapsed game time. Orders, energy
costs, chances and yields follow the same rules at every speed.

All seven tasks are complete locally. See the
[playtest guide](../docs/getting-started.md#accelerated-local-playtests).

## Which clock answers the question?

| Question                                                                       | Clock                                      |
| ------------------------------------------------------------------------------ | ------------------------------------------ |
| Is this checkpoint due? When did the pilot start, discover, arrive or finish?  | GameClock                                  |
| How much charge, shield strength, work or ore has accumulated?                 | GameClock                                  |
| How long has a worker held this claim? When may it retry?                      | Real UTC                                   |
| When should WordPress publish a delayed departure, expire a nonce or run cron? | Real UTC                                   |
| When should the client reconnect, poll, animate or time out?                   | Real elapsed time                          |
| When should an MCP client check back?                                          | Real estimate derived from a game deadline |

Keep [Date](../src/Helm/Lib/Date.php) as the UTC source. Give gameplay its own
clock. Keep the detached simulator and fixed-time tests independent of the running
Origin. A date shared across boundaries needs an explicit meaning. For example, a
visit lasts game minutes while its public log waits at least one real hour. Preserve
the privacy delay even at high speed.

## One timeline per Origin

Persist a real UTC anchor, a game UTC anchor and a positive integer speed together.
An untouched Origin runs at 1× with matching timestamps.

```text
game now = game anchor + (real now - real anchor) × speed
```

On a speed change, sample real time once, compute game time at the old speed and
save that pair with the new speed atomically. Keep the resulting offset at 1×. Never
rewrite individual deadlines or scale a cost or rate. A restart or a night offline
counts at the selected speed.

At 60×, a five-minute scan cycle becomes due after five real seconds. The worker may
run later. The next cycle still starts from the logical checkpoint. Keep the normal
worker cadence and measure the delay in play.

## Playtest workflow

1. Run `wp helm clock speed 60` once on the local Origin. Check both times and the
   saved factor with `wp helm clock status`.
2. Open or reload the Bridge. New requests and the next worker run read the saved
   speed. Reload any already-open tabs after an operator changes it.
3. Play normally, including leaving the game unattended. The selected speed persists
   across sessions until an operator sets another value.
4. Run `wp helm clock speed 1` to resume the normal pace when desired.

Changes are occasional setup operations. Skip live speed notifications, player
controls, manual time jumps, pause and rewind. Use the detached simulator for tests
that need to jump directly to a particular instant.

## Delivery order

| Task                                                        | Outcome                                                   |
| ----------------------------------------------------------- | --------------------------------------------------------- |
| [DEV-01](tasks/dev-01-time-scale-constant.md)               | Shared clock, persisted anchors and deterministic tests   |
| [CLOCK-01](tasks/clock-01-separate-queue-clock-domains.md)  | Worker claims and retries use the correct clocks          |
| [CLOCK-02](tasks/clock-02-advance-gameplay-on-game-time.md) | Gameplay, forecasts and history agree at equal game times |
| [CLOCK-03](tasks/clock-03-expose-game-time-to-clients.md)   | REST, live updates and MCP expose consistent timing       |
| [CLOCK-04](tasks/clock-04-synchronize-bridge-game-time.md)  | Bridge views follow the configured game clock             |
| [CLOCK-05](tasks/clock-05-control-local-game-speed.md)      | Local WP-CLI speed controls                               |
| [CLOCK-06](tasks/clock-06-verify-accelerated-gameplay.md)   | Two-pilot verification and operator guide                 |

Leave normal operation at 1×. Use explicit clock fixtures in tests.

## Acceptance

Compare two runs with the same fixtures, orders, random draws and elapsed game time.
Check checkpoint order, outcomes, costs, discoveries and inventory. Include a
restart, a missed ship update and a worker retry. Test continuity across a speed
change with a fixed clock. Run the normal suite at 1×. Verify the active Origin
through WordPress, the Bridge and authenticated MCP. Record the actual worker
cadence and observed lag separately from the predicted real wait.

## Verification record

-   **DEV-01** Origin and clock checks passed (54 tests). Two readers agreed after a
    minute at 60×. Returning to 1× preserved the offset and fractional seconds.
    Invalid input left the saved clock unchanged and an injected read failure
    returned 503.

-   **CLOCK-01** 217 queue, simulation and action tests passed. Five overdue jump
    legs resolved once at 1× and 60×. A 300-second deadline became eligible after
    five real seconds while live leases and the 60-second retry remained protected.
    PHPStan and PHPCS passed.

-   **CLOCK-02** 436 focused tests passed after the gameplay changes. Equal elapsed
    game time at 1× and 60× produced both finds at the same checkpoint, equal work
    and power spend, full shield and power recovery, and ten ore for 2 MJ. Pruning
    followed real time. PHPStan and PHPCS passed.

-   **CLOCK-03** 453 tests passed. REST and abilities returned matching action
    samples. The same order showed 300 seconds at 1×, five at 60× and zero when due
    without resolving it. Broadcast projections use the same resource. Live MCP
    verification follows in CLOCK-06.

-   **CLOCK-04** 1,408 browser unit tests and 59 Playwright checks passed. The route
    forecast shows game and real duration at accelerated speed. Expired countdowns
    wait for server confirmation. TypeScript and changed-file ESLint passed. Two-tab
    live verification follows in CLOCK-06.

-   **CLOCK-05** 10 CLI and clock tests passed. Fresh readers report five minutes of
    gameplay after five real seconds at 60×. The operator command checks the
    WordPress environment before mutation and accepts 1–3600×. Separate live
    invocations and worker restart follow in CLOCK-06.

-   **CLOCK-06** On `ad5be63`, two pilots at 60× split 15 ore into 10 and 5. REST
    and authenticated MCP reported zero wait while the worker was stopped. Both
    Bridge tabs caught up after reconnect. Two 288-game-second jumps finished 1.22
    and 1.17 real seconds after their deadlines. Median poll intervals were 1.37
    seconds under load with a one-second sleep and 5.23 seconds idle with the
    default five-second sleep. Five pilots then completed 100 rounds at 3600×,
    making 1,422 MCP calls and submitting 154 orders. All three cancellation
    conflicts cleared the next round. Restored 1× and default polling. Controlled
    tests verified real retry and publication delays. All 1,229 plugin tests, 1,408
    JS tests, 59 browser checks, lint, static checks and build passed.
