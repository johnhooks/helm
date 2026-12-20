# Make waypoint discoveries private to each pilot

Completed locally on `feat/private-node-discoveries` under
[NAV-11](tasks/nav-11-enforce-waypoint-visibility.md). Two pilots can find the same
point in space. Each pilot decides where to explore using only their own
discoveries. Their map persists across sessions.

## The flight to prove

Mira scans from Sol toward Tau Ceti. The first successful checkpoint reveals
waypoint W and a connection from Sol to W. Her ship runs out of power. Mira can
still see W in a new browser and a second Bridge tab. She has learned nothing about
the next leg.

Elias can see both stars. His waypoint list is empty. Asking for W by ID has the
same result as asking for a missing node. He cannot obtain a distance, target W or
use Mira’s edge. Switch to Elias in Mira’s browser and repeat.

Give Elias a discovery of W alone through a test fixture. He sees the same ID and
coordinates. He still cannot jump there. Have him independently chart the same leg.
Both pilots now know one shared edge with their own discovery times. Repeat without
the fixture to prove ordinary scanning works.

## Decisions

| Concern        | Rule                                                                                                                                                       |
| -------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| World identity | Keep one node per generated location and one edge per pair. Keep waypoint hashes, generation and coordinates unchanged.                                    |
| Visibility     | Public nodes include today’s visible star systems. Waypoints start hidden. Visibility is independent of node type and attached content.                    |
| Knowledge      | A pilot may read a public node or one they discovered. Knowing an edge grants its hidden endpoints. Knowing two nodes grants no edge.                      |
| Ownership      | Resolve discoveries for the ship owner, including background work. Use the authenticated pilot for player queries. Keep trusted world generation separate. |
| Durability     | WordPress owns discoveries across devices, interrupted scans and action cleanup. Preserve the first discovery time.                                        |
| Presentation   | Share the public catalog. Scope hidden rows, counts, revisions and derived map state to the pilot. A known isolated node can appear without a jump path.   |

[Node discoveries](../src/Helm/Navigation/Contracts/UserNodeRepository.php) and
[edge discoveries](../src/Helm/Navigation/Contracts/UserEdgeRepository.php) share
the same pilot identity. The [node API](../src/Helm/Rest/NodesController.php)
filters reads before serialization.
[Datacore](../resources/packages/datacore/src/db.ts) stores shared public rows
separately from pilot discoveries.

## Delivery order

1. [NAV-47 · Model visibility and pilot knowledge](tasks/nav-47-store-node-discoveries-per-pilot.md).
   Establish the shared rule and matching database and simulation behavior.
2. [NAV-48 · Grant knowledge during discovery](tasks/nav-48-record-endpoints-with-edge-discoveries.md).
   Commit each successful checkpoint atomically.
3. [NAV-49 · Verify fresh navigation state](tasks/nav-49-verify-fresh-navigation-state.md).
   Rebuild development data and test travel on the current schema.
4. [NAV-50 · Scope node reads](tasks/nav-50-scope-node-reads-to-pilots.md) and
   [NAV-51 · Guard navigation targets](tasks/nav-51-authorize-player-navigation-targets.md).
   Cover REST, abilities, planning and submission.
5. [NAV-52 · Isolate browser storage](tasks/nav-52-isolate-private-nodes-in-datacore.md)
   can start as soon as the visibility contract is settled.
6. [NAV-53 · Synchronize discoveries](tasks/nav-53-sync-private-nodes-with-routes.md)
   and
   [NAV-54 · Update the Bridge across tabs](tasks/nav-54-refresh-private-maps-across-tabs.md).
7. [NAV-55 · Verify multiplayer isolation](tasks/nav-55-verify-private-waypoint-discoveries.md).
   Record evidence here and update the developer guides.

Rebuild development sites and discard obsolete Datacore caches. Keep schema
version 1. Do not migrate legacy data or infer grants from old rows.

Ship the server and client changes together. An old browser cache cannot establish
knowledge. A previously downloaded location may be in someone’s memory, but Helm
must stop returning it or treating it as a valid target.

## Completion criteria

-   Run the flight above on a fresh Origin and with established routes. Include a
    ship parked at W and a jump already in progress.
-   Compare authorized IDs, coordinates, totals, direct lookups, route previews and
    allowed actions through REST, player abilities and the Bridge. Check the
    anonymous map and public catalog independently.
-   Exercise cold and warm starts, catalog replacement, REST fallback, manual sync,
    account switching and a discovery delivered to one tab. A failed update leaves
    the last complete authorized graph intact.
-   Run the relevant WordPress, simulation, browser and static checks. Record
    commands, results and anything verified only with fixtures.

## Verification

Tested production code at `687bdcc` with the NAV-55 regression tests in `af8e992`.
The local site and isolated WordPress suites started with empty databases. No server
records were migrated.

| Check                                          | Result                                                                                                                 |
| ---------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| `bin/test-wpunit` on WordPress 7.2 and PHP 8.5 | 1,122 tests and 11,688 assertions passed, including simulation                                                         |
| `composer analyse` and `composer lint`         | Passed                                                                                                                 |
| `bun run test`                                 | 1,395 tests passed                                                                                                     |
| `bun run test:e2e`                             | 58 Chromium tests passed                                                                                               |
| `bun run check-types` and `bun run lint:js`    | Passed                                                                                                                 |
| `bun run build`                                | Passed with webpack size warnings for the UI and an app chunk                                                          |
| Local site integration                         | Nine theme and site tests passed. Guest map, sign-in, Bridge, Timeline, worker and private subscription checks passed. |

The [simulation flight](../tests/Wpunit/Simulation/WorkScanTest.php) uses a 20 LY
corridor, controlled rolls and a depleted battery. The simulator gave the pilot a
second test ship to verify that the first leg remained usable after deleting the
failed scan. The other pilot first learned the node alone, then found the same edge
without changing the node discovery time.
[Ordinary scans](../tests/Wpunit/Simulation/ExplorationTest.php) also reused the
same geometry without a grant fixture. Forced write failures covered rollback and
retry. [Travel tests](../tests/Wpunit/Database/NodeDiscoveryTest.php) reinitialized
the installed schema and flushed caches during an active two-leg jump, with another
ship parked at a private waypoint.

A separate live check used two signed-in Chromium sessions, then changed accounts in
one profile. The clean catalog had 3,873 systems and 4,060 stars. A temporary
repository fixture connected Sol to waypoint 3874 at (1.5, 0, 0) using edge 1. The
first pilot saw one waypoint and one route. The second saw neither and received 404
on direct lookup. A node grant made the waypoint searchable without a Jump option.
An edge grant enabled Jump. WordPress, REST and the Bridge agreed on coordinates and
IDs. Edge discovery times stayed distinct at 05:01:28 and 05:02:34 UTC. The second
node grant remained at 05:02:32 UTC. Node discovery times are server records. Only
edges carry discovery times through to the browser. The fixture was removed after
testing.

[Browser tests](../tests-e2e/catalog.spec.ts) use intercepted REST responses and
real IndexedDB for independent profiles, cache replacement, paged fallback, missing
endpoints and manual sync. [Tab tests](../tests-e2e/datacore-tabs.spec.ts) use the
WordPress navigation store to verify both writers, Settings, missed notifications
and stale replies. The live check used grants to exercise the UI without waiting for
real-time scans. The simulation suite exercises the actual checkpoint logic.

### Remaining risks

-   A warm start reads all known hidden nodes. Monitor this if pilots accumulate
    large private maps.
-   Browser storage is scoped by pilot inside Helm. Anyone with direct access to the
    browser profile can inspect cached data. WordPress authorizes requests and
    actions independently of those rows.
-   During parallel validation six browser cases failed before the test harness
    initialized. Two separate full runs passed. A first local Bridge smoke test
    timed out waiting for the canvas and passed on repeat. No consistent trigger was
    identified.

## Outside this milestone

Keep scan difficulty, route seeding, star visibility, travel costs and public logs
unchanged. Passive detection, new celestial objects, discovery trading, team sharing
and wormhole travel are future gameplay decisions. A detectable signal could
eventually motivate a search without disclosing a waypoint.
