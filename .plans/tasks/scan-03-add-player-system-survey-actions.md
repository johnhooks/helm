---
status: done
area: exploration
priority: p2
depends_on:
    - scan-02-model-seeded-system-discovery-state
---

# Add timed player system surveys

## Problem

Players need an action that progressively reveals system contents without requiring a new map.

## Proposed solution

Add surveys through ActionFactory, ActionResolver, the existing queue and broadcasts. Validate the submitted node against the ship position and reject unsupported parameters. Use 60 seconds times the sensor survey multiplier, with a 30-second minimum, and charge the existing survey energy rate at launch. Persist only actual discoveries, with no per-phase log or extra runtime state for these single-completion actions. Expose the same rules through REST and abilities. Depleted targets may be recorded with an exhausted status rather than advertised as available. Do not add cancellation semantics.

Implemented locally as part of [the playable prototype](../system-discoveries.md). Final gameplay balance is deferred.
