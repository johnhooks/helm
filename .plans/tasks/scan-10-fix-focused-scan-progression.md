---
status: draft
area: exploration
priority: p1
---

# Fix focused scan progression after the first discovery

## Problem

In the [Sol playtest](../../tests/_data/scenarios/system-scan-playtests/README.md), a VRS Mk I in normal mode finds the only ore pocket after 2 hours. It then spends another 21 hours 25 minutes scanning until power depletion with no possible second finding. Salvage has the same bug after the first wreck. Restarting either search retains the growing power cost.

The [scan formula](../../docs/system-scanning.md) increases draw with accumulated work. The [generator](../../src/Helm/Discovery/Systems/Generation/CandidateGenerator.php) supplies exactly one candidate per focus at a fixed threshold. Changing draw alone can only change how long the empty search lasts.

## Proposed solution

Define how accumulated work, sensor specialization, power cost and the distribution of seeded discoveries interact. Deeper searches should have diminishing returns while further discoveries are possible. Define how a search behaves once it has exhausted its opportunities, including when resumed. Avoid spending a full charge on a search that cannot yield anything. Keep hidden contents private and preserve shared depletion.

Compare time to first and subsequent finds, time spent after the last find and energy spent across sensors and seeds. Cover both focuses, sparse and rich systems, and the existing `matrix` and `repeat-focus` cases. Verify that restarting cannot recreate a consumed reward.
