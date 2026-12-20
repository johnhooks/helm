---
status: draft
area: simulation
priority: p2
---

# Save and resume simulation worlds

## Problem

The simulator supports multiple ships and actions in a shared in-memory world, but
each new run starts fresh. A seed reproduces the initial world, not accumulated
discoveries, cargo, depleted deposits, or active operations. This limits extended
playtests and makes it difficult to continue an interesting world across sessions.

## Proposed solution

Add explicit save and load support for isolated simulation worlds. Resume from the
saved simulation time with ship state, loadouts, inventory and item identity,
navigation and private knowledge, shared deposits and wrecks, retained scan work,
action history, pending checkpoints, and random generator state intact. Preserve the
world seed and catalog inputs needed to generate previously unexplored systems
consistently.

Expose save and resume through the simulator CLI and document a multi-session
exploration, mining, and salvage example. Allow new actions and ships after loading.
Keep snapshots separate from the live game database and reject unsupported or
incomplete snapshot formats clearly. Save committed state between processing
transactions and do not restore transient worker locks.

Support bounded runs over days or weeks of game time, with a concise report of
elapsed time, acquisitions, energy, depleted targets, and stop reasons. Build on the
existing action processor and repository interfaces rather than implementing a
second set of game rules. Continuous mining and salvage can be included as those
actions become available; snapshot support must not depend on introducing new
gameplay.

## Validation

-   Compare an uninterrupted run with the same run saved, loaded into a fresh
    environment, and continued. Final world state and subsequent random outcomes
    must match.
-   Save with active actions and verify checkpoint timing, energy accounting, and
    accumulated results resume without duplicate awards or lost progress.
-   Verify two pilots retain separate knowledge while sharing depletion and original
    salvaged item identities across reloads.
-   Continue into an unexplored system after loading and verify seeded contents
    match the uninterrupted run.
-   Verify save and load do not read or mutate live game state, and loading a
    snapshot twice creates independent worlds.
