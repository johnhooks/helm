---
status: draft
area: exploration
priority: p2
---

# Define initial system discoveries

## Problem

Route scans and jumps let players reach systems, but arrival offers little to do.
The existing system-scanning document covers planets, maps, trading, and discovery
credit together. Implementing that whole design would require too many gameplay
decisions before exploration has a useful payoff.

## Proposed solution

Define the smallest catalog that supports discovering something useful and acting
on it. Start by evaluating one mineable resource deposit as the first playable
reward. For each included discovery, describe what a scan reveals, the follow-up
action, its benefit to the player, and whether the object can be exhausted.
Decide a minimal resource identity, quantity model, and starter equipment needs
so the mining task has a concrete target.

Consider planets, mineral deposits, unidentified contacts, salvageable equipment,
and unusual phenomena as future possibilities without requiring all of them in
the initial implementation. Distinguish objects that always remain discoverable
from rewards that can be consumed. Decide which information is already public
catalog knowledge and which must be learned by scanning. Avoid inventing a
complete mining economy, naming workflow, or investigation system here.

Define the first scan's scope and selection rule, including whether it reveals
one object or several, whether it can find nothing, and what repeat scans do.
An ordered candidate list filtered by player knowledge and availability is an
acceptable starting point. Scanning does not claim or consume an object.

Record these decisions in the system-scanning documentation, with a short example
of two players finding the same deposit and competing to extract its resources.
A system map is not required for this feature.

Part of [system discoveries](../system-discoveries.md).
