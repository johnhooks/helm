# Follow ship actions through game time

Make it possible to explain a ship's changing state between pilot decisions, even
when the worker catches up many intervals at once. See
[the proposal](../docs/ideas/ship-action-diagnostics.md) for the five-pilot baseline
and example records.

## Delivery order

1. [Normalize ship and action log context](tasks/actions-21-normalize-ship-and-action-log-context.md).
2. [Trace ship checkpoint timing and outcomes](tasks/actions-22-trace-ship-checkpoint-timing.md).
3. [Explain ship action calculations](tasks/actions-23-explain-ship-action-calculations.md).
4. [Connect playtests to ship diagnostics](tasks/actions-24-connect-playtests-to-ship-diagnostics.md).
5. [Verify ship diagnostic isolation and overhead](tasks/actions-25-verify-ship-diagnostic-isolation.md).

## Boundaries

Keep ordinary logs compact. Detailed records are private, disposable JSON lines. Do
not add tables, columns, public response fields, extra game queries or random draws.
Preserve gameplay, queue ordering and the detached simulator. Use the existing
logger. [OpenTelemetry](tasks/actions-07-add-shared-opentelemetry-action-traces.md)
remains separate.

## Acceptance

Reconstruct a quiet and a productive checkpoint with the rates, timing and energy
actually used. Separate a rejected or retried operation from an applied change. Show
that logging can fail without affecting an order. Demonstrate the same logical
progress at normal and accelerated speed, and join a live pilot's decision to the
corresponding records without exposing hidden evidence to the pilot.

## Verification

Completed locally. See the [operator guide](../docs/dev/ship-action-diagnostics.md)
for the capture procedure, live two-pilot results, query comparison and cost
measurements. The real worker ran at 600×. Controlled replays covered both 1× and
600×, including a failing logger. Private logs and pilot credentials stay outside
the repository.
