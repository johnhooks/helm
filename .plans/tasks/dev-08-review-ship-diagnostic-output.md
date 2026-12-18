---
status: draft
area: dev
priority: p3
---

# Review the ship diagnostic readout

## Problem

`wp helm ship diagnostic` printed `100%n` for power and core life on
Horizon. The same table appears after `wp helm ship create`, which the
local stack uses during setup.

## Proposed solution

Compare the Bridge's ship systems, loadout and cargo views with what a
pilot can inspect through `helm/inspect-ship` and `helm/get-product` over
MCP. Identify missing player information and recommend where to extend
the Abilities API.

Check for operator and script use of the CLI output. If the table still
serves a purpose, compare it with and without terminal colors. Otherwise,
recommend how setup should confirm ship creation without the readout.
