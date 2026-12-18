# Make waypoint discoveries private to each pilot

In progress on `feat/private-node-discoveries` under [NAV-11](tasks/nav-11-enforce-waypoint-visibility.md). Two pilots
can find the same point in space. Each pilot decides where to explore using
only their own discoveries. Every ship that pilot owns shares the resulting map.

## The flight to prove

Mira scans from Sol toward Tau Ceti. The first successful checkpoint reveals
waypoint W and a connection from Sol to W. Her ship runs out of power.
Mira can still see W from a second ship, a new browser and a second Bridge
tab. She has learned nothing about the next leg.

Elias can see both stars. His waypoint list is empty. Asking for W by ID
has the same result as asking for a missing node. He cannot obtain a distance,
target W or use Mira’s edge. Switch to Elias in Mira’s browser and repeat.

Give Elias a discovery of W alone through a test fixture. He sees the same
ID and coordinates. He still cannot jump there. Have him independently
chart the same leg. Both pilots now know one shared edge with their own
discovery times. Repeat without the fixture to prove ordinary scanning works.

## Decisions

| Concern | Rule |
| --- | --- |
| World identity | Keep one node per generated location and one edge per pair. Keep waypoint hashes, generation and coordinates unchanged. |
| Visibility | Public nodes include today’s visible star systems. Waypoints start hidden. Visibility is independent of node type and attached content. |
| Knowledge | A pilot may read a public node or one they discovered. Knowing an edge grants its hidden endpoints. Knowing two nodes grants no edge. |
| Ownership | Resolve discoveries for the ship owner, including background work. Use the authenticated pilot for player queries. Keep trusted world generation separate. |
| Durability | WordPress owns discoveries across ships, devices, interrupted scans and action cleanup. Preserve the first discovery time. |
| Presentation | Share the public catalog. Scope hidden rows, counts, revisions and derived map state to the pilot. A known isolated node can appear without a jump path. |

Model private knowledge on [user edges](../src/Helm/Navigation/Contracts/UserEdgeRepository.php).
The [edge API](../src/Helm/Rest/EdgesController.php) and jump validator
already enforce discovery. Preserve those contracts. The current
[node API](../src/Helm/Rest/NodesController.php) checks login alone and
[Datacore](../resources/packages/datacore/src/db.ts) keys nodes by ID alone.
Both boundaries need to change together.

## Delivery order

1. [NAV-47 · Model visibility and pilot knowledge](tasks/nav-47-store-node-discoveries-per-pilot.md).
   Establish the shared rule and matching database and simulation behavior.
2. [NAV-48 · Grant knowledge during discovery](tasks/nav-48-record-endpoints-with-edge-discoveries.md).
   Commit each successful checkpoint atomically.
3. [NAV-49 · Verify fresh navigation state](tasks/nav-49-verify-fresh-navigation-state.md).
   Rebuild development data and test travel on the current schema.
4. [NAV-50 · Scope node reads](tasks/nav-50-scope-node-reads-to-pilots.md)
   and [NAV-51 · Guard navigation targets](tasks/nav-51-authorize-player-navigation-targets.md).
   Cover REST, abilities, planning and submission.
5. [NAV-52 · Isolate browser storage](tasks/nav-52-isolate-private-nodes-in-datacore.md)
   can start as soon as the visibility contract is settled.
6. [NAV-53 · Synchronize discoveries](tasks/nav-53-sync-private-nodes-with-routes.md)
   and [NAV-54 · Update the Bridge across tabs](tasks/nav-54-refresh-private-maps-across-tabs.md).
7. [NAV-55 · Verify multiplayer isolation](tasks/nav-55-verify-private-waypoint-discoveries.md).
   Record evidence here and update the developer guides.

Rebuild development sites and discard obsolete Datacore caches. Keep schema
version 1. Do not migrate legacy data or infer grants from old rows.

Ship the server and client changes together. An old browser cache cannot
establish knowledge. A previously downloaded location may be in someone’s
memory, but Helm must stop returning it or treating it as a valid target.

## Completion criteria

-   Run the flight above on a fresh Origin and with established routes.
    Include a ship parked at W and a jump already in progress.
-   Compare authorized IDs, coordinates, totals, direct lookups, route
    previews and allowed actions through REST, player abilities and the
    Bridge. Check the anonymous map and public catalog independently.
-   Exercise cold and warm starts, catalog replacement, REST fallback,
    manual sync, account switching and a discovery delivered to one tab.
    A failed update leaves the last complete authorized graph intact.
-   Run the relevant WordPress, simulation, browser and static checks.
    Record commands, results and anything verified only with fixtures.

## Outside this milestone

Keep scan difficulty, route seeding, star visibility, travel costs and public
logs unchanged. Passive detection, new celestial objects, discovery trading,
team sharing and wormhole travel are future gameplay decisions. A detectable
signal could eventually motivate a search without disclosing a waypoint.
