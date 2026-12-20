# Run ship actions directly from the game queue

Ships should advance while every pilot is offline. A host with system cron can check
once a minute. A supervised host can check every five seconds. In either case a
single WP-CLI invocation should claim work that is due now, apply a bounded amount
of it and exit.

## Why try a direct worker

On `main`, [ActionProcessor](../src/Helm/ShipLink/ActionProcessor.php) registers a
recurring Action Scheduler sweep. Host cron can run just before the sweep is due and
leave a checkpoint waiting through another interval.

The deadline scheduling experiment added a planner, a second set of job times and
filters to isolate ship jobs from general runners. We reproduced a case where a
general CLI run with its own group exclusions claimed a ship job and marked it
failed. Reading the existing ship action table directly removes that handoff. The
tradeoff is booting WordPress on every poll, even when the queue is empty. Measure
that cost before considering a persistent worker.

## Boundaries

-   Use `helm_ship_actions` as the only ship queue. Preserve one active action per
    ship. Keep game deadlines, claim leases and technical retries distinct.
-   Keep the [repository](../src/Helm/ShipLink/Contracts/ActionRepository.php),
    processor and resolvers responsible for claiming, advancing and applying work
    respectively. Share gameplay behavior with the simulator.
-   Keep Action Scheduler available for star and planet generation and other
    plugins. Web requests, Heartbeat and Reverb never drive the ship queue.
-   Keep the existing diagnostic command. Defer persistent PHP processes, external
    queues, global ordering across workers and changes to gameplay or Bridge polling
    frequency.

## Delivery sequence

The first three tasks protect checkpoint correctness under either dispatch design.
The remaining tasks cover the direct worker and its operation.

1. [Reject unsaved claims](tasks/actions-09-reject-unsaved-queue-claims.md) so a
   failed claim cannot produce game effects.
2. [Guard reclaimed checkpoints](tasks/actions-08-guard-reclaimed-mining-checkpoints.md)
   using the [documented lock order](../docs/dev/database-locking.md).
3. [Order overdue checkpoints](tasks/actions-10-order-overdue-recovery-checkpoints.md)
   within each claim set.
4. [Separate technical retries from game time](tasks/actions-16-separate-retries-from-game-time.md).
5. [Run a bounded direct worker](tasks/actions-17-run-ship-actions-directly.md).
6. [Expose blocked actions and recovery](tasks/actions-18-diagnose-and-resume-blocked-actions.md).
7. [Configure cron and supervised operation](tasks/actions-19-configure-direct-ship-worker.md).
8. [Verify recovery, delivery and cost](tasks/actions-20-verify-direct-ship-queue.md).

## Completion criteria

-   A newly due checkpoint is eligible on the next poll. An idle poll creates no
    ship jobs or claims. Only the direct worker or an explicit diagnostic invocation
    advances ships.
-   Concurrent workers, a failed write, a restart or a stale claim cannot duplicate
    an award, a charge or a committed event. A broken row cannot prevent healthy
    ships from using the remaining processing budget.
-   Both deployment modes work without page traffic or a relay. Operators can
    distinguish an idle queue, a stopped worker and a blocked checkpoint.
-   Record idle cost, backlog throughput and deadline-to-commit delay for both
    modes. Report commit-to-display delay separately for Reverb and Heartbeat.
    Compare against the recurring sweep for the same workload.

## Local verification

Tested a fresh version 1 schema on WordPress 7.2, PHP 8.5.13 and MariaDB 10.6.20.
The worker ran in separate WP-CLI processes. No schema migration or existing player
database was used.

### Cost and throughput

The comparison used temporary tables on the same host with Reverb publishing
disabled. The baseline was the recurring sweep in `3165df7` when its job was due.
Timings cover the command after WordPress loaded and exclude fixture setup. Idle
figures are medians of five runs. The other cases are single samples using the same
survey workloads.

| Workload                                  | Direct poll             | Recurring sweep       |
| ----------------------------------------- | ----------------------- | --------------------- |
| Idle                                      | 2.08 ms, 4 queries      | 6.83 ms, 27 queries   |
| One survey checkpoint                     | 2.83 ms, 23 queries     | 8.32 ms, 46 queries   |
| 100 survey checkpoints due 29 seconds ago | 100 completed in 124 ms | 50 completed in 72 ms |

A full idle WP-CLI invocation took a median of 192 ms over five runs. WordPress
startup dominates the cost. A five-second loop pays this cost more frequently than
minute cron. These samples do not measure sustained throughput or predict latency on
another host.

### Timing and recovery

-   Two cron invocations a minute apart processed a survey 51 seconds after its
    deadline. The five-second loop processed a separate survey about 2.3 seconds
    after its deadline. Both used real clocks for polling.
-   Two signed-in Timeline views showed the same committed survey cycle without
    reloading. Reverb displayed it within about 0.1 seconds of the observed commit.
    Heartbeat displayed it about 34 seconds later with a 60-second interval. The
    database observer sampled every 50 ms.
-   After one process exited with a claim, two simultaneous polls at a simulated
    time beyond lease expiry applied exactly two due cycles. The outbox contained
    one action and one state event per checkpoint.
-   Injected database timeouts with an accelerated test clock preserved the deadline
    through delays of 1, 2 and 5 minutes. The fourth failure kept one completed
    cycle, showed the generic error on the live Timeline and freed the ship for
    another survey. No database details reached the card.
-   Two competing resume commands on a repaired unreadable record yielded one
    success and one rejection. The following poll applied one cycle. A general queue
    run with an explicit exclusion executed the star and planet callbacks on empty
    slices and left due ship work alone.
-   Startup failure, repeated start, stale health timestamps and a stopped loop were
    exercised in a disposable container. Plugin tests, site tests, PHPStan, PHP lint
    and browser checks passed.
