---
status: done
area: ui
priority: p2
depends_on:
    - scan-03-add-player-system-survey-actions
---

# List known system discoveries

## Problem

A player needs to inspect findings and choose recovery actions while keeping the star map usable.

## Proposed solution

Open a System discoveries modal from a star’s context menu and keep the ship log in the sidebar. Show a small scrollable table of recorded facts, recovery buttons and recovered cargo. Selecting another star reopens its recorded discoveries; remote records remain historical and recovery requires physical presence. An authenticated read endpoint returns only the current player’s observations and cargo. Refresh after action updates through the existing live store. Include loading, empty and failure states. Format stored observations as readable facts and give the table room in the existing LCARS modal.

Implemented locally as part of [the playable prototype](../system-discoveries.md). Final gameplay balance is deferred.
