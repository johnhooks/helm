---
status: done
area: testing
priority: p2
---

# Playtest the system discovery prototype

## Problem

We need a playable experiment before committing to a larger exploration design.

## Proposed solution

Exercise survey, private discoveries, mining and salvage through real scheduled actions and a basic browser interface. Verify two-player shared consumption, exhausted finds, capacity, location and replay behavior. Document controls, timings, intentional shortcuts, validation and questions to answer while playing. Leave the prototype ready to try locally without altering an existing player action.

See [the milestone](../system-discoveries.md) for agreed prototype boundaries.

## Validation

968 PHP tests and 1,191 JavaScript tests pass. Types, lint, PHPStan and the production build pass. A browser playtest completed one survey through real cron and WebSockets, then accelerated only fixture actions to verify mining and actual component transfer. Two independent recovery processes contended for three final units and awarded three total. Temporary fixtures and their session were removed. See [playtest notes](../../docs/dev/system-discovery-prototype.md).

## Simulator and database review

Sixteen simulator tests now use the real action lifecycle with memory
repositories. The existing CLI runs the checked-in discovery and salvage scenario
with isolated containers, equipment profiles and private pilot identities. Actual
concurrent database processes verify first materialization, same-pilot progress
and final-unit/module contention. See [the integration review](../../docs/dev/system-discovery-review.md) for outcomes and reproduction.
