---
status: done
area: navigation
priority: p1
---

# Add private node discoveries

## Problem

Edge discoveries belong to individual players, but navigation nodes are globally
readable by any logged-in player. The node API allows listing waypoints and
fetching their coordinates by ID without checking discovery. The client can
fetch the entire node collection, so hiding undiscovered locations in the map
alone does not enforce private exploration.

Waypoints are shared locations generated from deterministic route inputs.
Discovering one should reveal it only to the discovering player. Another
player must discover that same location independently before it appears on
their map or becomes accessible through player-facing APIs.

Visible stars are public because players can observe them. That does not make
every location public. Future hidden black holes, rogue planets between stars,
and wormhole entrances need the same private discovery model. Deriving all node
knowledge from discovered edges cannot represent finding a location without
also finding a travel connection.

## Proposed solution

Use the [private node discoveries milestone](../private-node-discoveries.md)
as the delivery plan. This ticket tracks the whole outcome. Start with
[NAV-47](nav-47-store-node-discoveries-per-pilot.md). Keep the same shared
geometry and per-player knowledge model used by edges.

## Acceptance criteria

-   Preserve the first discovery across ships, devices, retries and action
    cleanup. Grant hidden endpoints with a discovered edge. Allow a pilot
    to know a location independently of any edge.
-   Enforce visibility in REST, abilities, target validation, previews and
    travel. Preserve internal world reads and authorized operator access.
-   Keep routes, occupied waypoints and active jumps usable across reloads.
    Discard untrusted browser rows and protect the shared public catalog.
-   Complete the [two-pilot flight](../private-node-discoveries.md#the-flight-to-prove)
    and attach verification results before closing this ticket.

## Verification

NAV-47 through NAV-55 were committed individually. The [verification record](../private-node-discoveries.md#verification) covers independent discovery, authorization, cleanup, travel, live account changes and browser recovery on a fresh installation.
