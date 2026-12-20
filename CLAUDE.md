# Helm

A slow, asynchronous space exploration game built on WordPress.

## Conversational Style

-   Keep answers short and concise
-   No emojis in commits, issues, PR comments, or code
-   No fluff or cheerful filler text
-   Technical prose only, be kind but direct

## What This Is

Helm is a space MMO where WordPress is the game server. Players are WordPress users.
Ships are player-owned entities stored as data. The game runs on a single WordPress
instance (the "Origin") that tracks all state, processes work, and manages the
economy.

Actions take real time. Scans take hours. Travel takes days. You check in between
meetings, before bed, over morning coffee.

For the full vision, see `docs/vision.md`. For the lore, see `docs/lore.md`.

## Development Status

Helm is in active development, not a live game. Some features and controls are
intentionally unfinished while gameplay decisions remain open. Distinguish known,
deferred work from regressions; do not treat every loose end as a release blocker or
implement behavior without an agreed design.

Cancellation is action-specific. Check
[the registered handlers](src/Helm/ShipLink/ActionType.php) and
[documented behavior](docs/dev/abilities.md#action-cancellation). Jump cancellation
and other undecided behavior remain deferred. Do not infer gameplay rules from a
button.

## Local playtesting

We learn how Helm plays by experimenting. Local test worlds are disposable. When
asked to run a local gameplay test, reset and reseed the database first. Do not back
it up, ask for confirmation or wait for active orders to finish. Use existing game
data only when the request specifically calls for it.

Keep resets scoped to local test data. Preserve source changes and configuration.

## Failure handling

Design for normal use and expected failures. When an assumption breaks, stop the
affected operation safely, preserve data integrity and give the player or operator a
clear message. Log enough context to diagnose what happened, including the
operation, relevant IDs and the underlying cause. Keep secrets out of logs and
technical details out of player-facing messages.

Protect permissions, progress and ownership up front. For example, a worker must
never award the same cargo twice. For uncommon failures, start with useful
diagnostics. Let observed frequency and impact guide whether a dedicated recovery
path is worth its complexity.

## Design

Use [helm-design](.agents/skills/helm-design/SKILL.md) when planning, building or
reviewing player-facing UI. Start with the [design system](docs/design-system.md)
and the nearest working example. Evolve shared components through Storybook and
check them in the screen where the pilot uses them.

## Code review

Check project conventions during every code review and before handing off your own
changes. Use the relevant skills automatically, including both sides of a change
that crosses the API.

-   [helm-php-review](.agents/skills/helm-php-review/SKILL.md) for the WordPress
    plugin, PHP services and tests.
-   [helm-js-review](.agents/skills/helm-js-review/SKILL.md) for JavaScript,
    TypeScript, React, browser data flow and tests.

Trace the changed behavior through its callers and tests. Distinguish regressions
from existing issues, proposals and deferred work. For each material finding, give
the location, trigger, observable consequence and smallest useful fix. Say what you
verified and what remains an inference. A clean review is a valid outcome.

Keep reviews read-only unless asked to make changes. Retain regression tests for
important observable behavior. A focused one-off check can be enough for low-risk
changes already covered elsewhere.

## Core Concepts

### ShipLink

ShipLink is the abstraction layer for ship state.

### Timestamp-Based State

State is calculated from the last known value plus elapsed time. State is always
accurate on demand. Background ticks handle complex interactions and fire threshold
events.

### DSP

DSP is the scanning and detection engine. It is modeled after submarine warfare.
Ship actions emit waves through subspace, and sensors detect those waves against a
noise floor. See `docs/dev/dsp.md`.
