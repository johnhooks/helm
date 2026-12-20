---
status: draft
area: dev
priority: p1
---

# Reject failed fitted component queries

## Problem

[DB-01](../database-failure-survey.md) reproduced two independent failures.
`WpdbInventoryRepository::findFittedByLocation()` returned HTTP 200 with
zero systems through the systems endpoint for a ship fitted with five.
`WpdbLoadoutFactory::build()` constructed a loadout with zero footprint
instead of 100. This could produce the symptom in
[UI-08](ui-08-investigate-ship-systems-loadout-assert.md). Its
original cause remains unknown.

## Proposed solution

Check each JOIN before projecting rows or building a loadout. Throw with
the ship ID and cause. Keep a successful empty query distinct. Verify a
safe failure for direct and embedded REST reads, inspection and refits.
Check that a failed refresh preserves the last good systems in the Bridge
and that a failed worker read leaves inventory and charge unchanged.
