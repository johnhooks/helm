---
status: done
area: exploration
priority: p2
depends_on:
    - scan-04-list-known-system-discoveries
---

# Mine shared resource deposits

## Problem

A survey finding needs a reward that pilots can collect without duplicating a shared reserve.

## Proposed solution

Recover up to ten units per cycle using existing resource products and ship cargo. Each 60-second cycle is prepaid at 2 MJ. Recheck the known target, ship location, current shared reserves and cargo volume at every checkpoint. Commit depletion, cargo credit, action results and ship state together. Continue until stopped, exhausted, cargo full or unable to power another cycle. If another pilot exhausts the pocket, complete without another award and update the acting pilot’s observation. Retain earlier acquisitions; unfinished or contested cycles are not refunded. Transient lock contention keeps the checkpoint retryable. Dedicated mining equipment, final pacing, refining and markets remain deferred.

Implemented locally as part of [the playable prototype](../system-discoveries.md). Final gameplay balance is deferred.
