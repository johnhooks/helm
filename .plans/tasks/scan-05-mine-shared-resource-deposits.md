---
status: draft
area: exploration
priority: p2
depends_on:
    - scan-04-list-known-system-discoveries
---

# Mine shared resource deposits

## Problem

A discovery needs a practical payoff. A mineable deposit provides a first reason
to survey a system, stay there, and return with an appropriate ship configuration.
Separate player knowledge must not turn one shared deposit into a fresh reward
for every player who finds it.

## Proposed solution

Make the first resource deposit from scan-01 usable through a timed mining action.
Require the ship to be present and the player to know the target. Apply the agreed
starter equipment requirements and keep the first implementation to one resource
and a modest extraction model. Reuse existing action processing, power accounting,
cargo, inventory, abilities, and live updates where applicable. Define the minimal
resource-product representation needed for cargo without adding refining, markets,
or a full equipment catalog.

At extraction, atomically check and reduce the shared remaining quantity and
credit only the amount actually extracted to the ship. Enforce cargo capacity and
resource costs in that same outcome. Two ships must never both receive the final
units. Retries must not repeat depletion, reward delivery, or charges.

Finding or starting to mine a deposit does not implicitly reserve its entire
contents. Define the result when another ship exhausts it before extraction.
Preserve the player's discovery record while recording their new observation of
the exhausted deposit. Do not push another player's private observations into it.

Expose the action from the discoveries table and show a clear timeline result.
Test two ships contending for the last units, insufficient cargo or power, and
repeated processing of a completed extraction. Verify that another scan or system
regeneration cannot recreate consumed resources.

Part of [system discoveries](../system-discoveries.md).
