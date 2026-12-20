---
status: draft
area: economy
priority: p1
---

# Design cargo storage at NPC stations

## Problem

In a 250-round playtest, Meridian mined 1,996 units of ore at 199.6 m³ of a 200 m³
hold. The next batch would not fit. The pilot spent the final 74 turns waiting with
nowhere to unload. [Smaller batches](scan-11-fit-mining-batches-to-cargo-space.md)
would use the remaining space but leave the pilot with the same problem.

## Proposed solution

Define the first useful [NPC station service](../../docs/stations.md). Start with a
station at Sol and consider a second outpost far enough away to make route choice
matter. Pilots should be able to locate stations and check known routes before
committing to a haul.

Test an immediate **Unload ore** command for an idle ship in the station’s system.
Let the pilot store or retrieve selected cargo, including loose components. Keep
each pilot’s inventory private and local to that station. Compare this with
automatic overflow while mining in a station system. Check whether unattended
storage makes hold size or hauling irrelevant.

Explore how settlement affects deposits. Keep enough ore at Sol to teach the first
mining trip. Try smaller deposits there, intermediate yields near other NPC stations
and normal yields elsewhere. Compare against unchanged yields before tuning. Measure
ore delivered per game hour including search, travel and recharge. Keep wreck
hunting independent of ore depletion.

Describe the same trip through the Bridge and MCP. A pilot should be able to return
with a full hold, unload, depart and resume mining. Check that two pilots using one
station cannot access each other’s goods and that concurrent transfers cannot
duplicate or lose cargo. Leave docking, markets and station construction for
separate decisions.
