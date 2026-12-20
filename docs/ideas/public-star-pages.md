# Public star pages and ship logs

Someone visits Origin, picks Proxima Centauri on the map and reads about
a ship that spent three days there trying to chart a route. They pick a
fainter star nearby. The map glides over to it. Only one ship has signed
the log, twice, six months apart.

You can spend an evening exploring Helm this way before you have a ship
of your own.

This proposal revisits the [WordPress discovery and guestbook idea](wp-native-discovery.md).
Give every star a public page from day one. Let the history of exploration
accumulate as pilots play. A star with an empty log is worth finding too.

## A page for every star

Open a star’s permalink and the map starts centered on that star. Beside
it, show the common name, catalog designation, spectral class and distance
from Sol. Below the map, show the system log, newest entries first. Keep a
small **Bridge** link beside the link to the pilot’s manual.

A busy transit hub might have a quiet log. “No entries yet” leaves room
for ships that passed through without making a discovery. The map’s ship
presence switch shows where ships were when the page loaded.

Helm stores stars as published `helm_star` posts. The
[post type](../../src/Helm/PostTypes/PostTypeRegistry.php) now has public
permalinks, REST access and comment support. New stars start with visitor
comments and pingbacks closed. Origin’s `single-helm_star.php` template
shares the map with the homepage and shows approved comments. Other themes
can present the same posts and logs in their own way.

## Keep the map in place

Dragging, orbiting and zooming only change the view. Selecting a star is
like following a link. The camera starts moving immediately while the
star’s page loads. Keep the viewing angle and zoom as the reader moves
between stars. Back should fly them to the previous star.

The [public map](../../resources/packages/astrometric/src/public-map.ts)
already picks stars, animates the camera and respects reduced motion.
Themes opt into navigation by setting `data-system` on `.helm-public-map`
to a catalog ID, or an empty string for the starting view. The map emits
`helm:select-star` with that value in `event.detail`. Updating the attribute
moves the camera without emitting another selection. Once focused, the
map keeps the reader’s zoom between stars.

Resolve a catalog ID with `GET /wp-json/wp/v2/stars?catalog_id=SOL&_fields=link`.
Use the returned WordPress permalink for navigation. The public endpoint
can return an empty list if the destination is unavailable.

Use the WordPress Interactivity API’s
[region-based navigation](https://developer.wordpress.org/block-editor/reference-guides/interactivity-api/core-concepts/client-side-navigation/).

-   Keep the canvas outside the router regions so it stays mounted. Use
    matching regions for the introduction or star details and the log,
    including its pagination. Leave the log region empty on the homepage.
-   Connect a selected star’s catalog ID to its WordPress permalink. The
    [map’s numeric IDs](../../resources/packages/astrometric/src/components/sky/public-sky.ts)
    are local to the chart. A star page should also expose its catalog ID
    so direct visits and browser history can focus the right star.
-   While moving, label the destination and show that its log is loading.
    If the reader selects another star, only the latest selection should
    update the page. Paging through older logs should leave the camera alone.
-   Offer ordinary links to nearby stars. Readers can use the keyboard,
    open another tab or explore with JavaScript disabled. A shared URL
    should open the complete page with its comments.

## Departure logs

**A notable visit earns one entry when the ship leaves.**
A ship can fly a familiar route a hundred times without adding a single
comment. The pilot still has the full Timeline in the Bridge.

Imagine Peregrine spending three days
at Proxima Centauri. Two attempts to chart the same passage end when the
ship runs out of power. The third succeeds. The pilot then leaves along
a different, familiar route. Proxima gets one entry.

> **Peregrine · Proxima Centauri**
>
> 1 new passage
>
> Twice we had to stop for power. On the third try we put the passage on the map.

The log says nothing about which way Peregrine went. A return visit
spent recharging before the same jump would leave the log quiet.

### First implementation

A visit starts where a jump order ends. The first successful leg of
the next order closes it, even when a later leg fails. Intermediate
stops are silent. A rejected order leaves the visit open.

[VisitHistory](../../src/Helm/ShipLog/VisitHistory.php) reads the ship’s
actions back to its previous transfer. It favors the passage that took
the most attempts and breaks ties in favor of the most recent discovery.
Only attempts from the same visit, origin and target contribute details.

[DepartureLog](../../src/Helm/ShipLog/DepartureLog.php) stores the ship
and pilot snapshots, neighboring nodes, visit times, action references
and public facts in the jump’s private runtime state. A ship that started
here may have no inbound order or known arrival time. Helm schedules
one Action Scheduler job per qualifying visit, passing just the jump ID.
At 10:47 UTC the earliest publication is 12:00 UTC. A transfer at exactly
11:00 UTC is eligible in that same batch. The runner can deliver later.
The comment and RSS feed show the publication time.

[Publisher](../../src/Helm/ShipLog/Publisher.php) posts one approved
comment under the ship name, without linking a WordPress account.
[VisitRepository](../../src/Helm/ShipLog/Contracts/VisitRepository.php)
keeps the journal independent of storage. [CommentVisitRepository](../../src/Helm/ShipLog/CommentVisitRepository.php)
stores the private snapshot in protected comment metadata. The comment
body contains only the published paragraph. The theme can request a short
public summary from the `helm_visit_details` filter and display it under
the ship name and publication date. Replays check the jump under lock.
A moderator can hide or remove the entry without a retry recreating it.
A scheduling failure leaves the jump intact and logs the action ID.
An operator can replay the hook after the cutoff with the original ID
while the jump still exists.

```sh
wp eval 'do_action( "helm_publish_departure_log", 123 );'
```

Only new scan checkpoints can establish that a connection was new to
the pilot. There is no automatic backfill of older visits.

### What earns an entry?

| Event during the visit                                           | Treatment                                                                    |
| ---------------------------------------------------------------- | ---------------------------------------------------------------------------- |
| Earliest recorded arrival at this system                         | Mark the first recorded arrival even if another pilot leaves sooner.         |
| First arrival here for this pilot                                | Mark the pilot’s first visit. Returning to the system preserves that record. |
| Complete a passage new to the pilot                              | Record the passage and any related setbacks.                                 |
| Make a new find during a system scan                             | Count new observations. Keep their identities private.                       |
| Recover equipment from a wreck                                   | Record the recovery even if the operation ends early.                        |
| Mine after an empty attempt at the same deposit                  | Record the eventual success.                                                 |
| Scan without a discovery, mine routinely or follow a known route | Stay quiet unless another event qualifies.                                   |

Firsts start when arrival tracking begins. The successful transfer that
ends a jump order establishes arrival order, independently of when a
pilot departs or a comment is published. A starting location alone gives
no evidence of arrival. The system-wide marker takes precedence over a
personal first in the summary.

The [scan resolver](../../src/Helm/ShipLink/Actions/ScanRoute/Resolver.php)
can finish an attempt without finding anything. It can also encounter a
connection the pilot already knows. The [player edge repository](../../src/Helm/Navigation/WpdbUserEdgeRepository.php)
reports whether the pilot actually gained a connection. A duplicate
leaves the discovery date unchanged.

A scan must reach its target and at least one attempt during this visit
must have added a connection along the way. A waypoint found before a
power interruption can therefore count when a later attempt finishes
the passage.

Reserve “first on this Origin” for a verified first. A new connection
between two nodes and the first complete passage between two systems
are different claims. Until we define and record the latter, say what
the ship charted for its own pilot.

For a multi-star system, publish on the
[primary star](../../src/Helm/Celestials/CelestialService.php). A
companion page could link to that log later. A waypoint without a
public star page gets no comment.

Start with automatic entries only. If pilots can later sign the log
themselves, keep the original guestbook rule requiring a ship in the
system at the time of posting.

### The history of a place

Read the page from the perspective of someone who has never been here.
Routine entries should sound familiar. A different voice should make a
reader pause. Imagine four entries at the same star.

| Published   | Ship      | Log                                                                        |
| ----------- | --------- | -------------------------------------------------------------------------- |
| December 3  | Peregrine | First recorded arrival. We charted a direct passage.                       |
| December 8  | Wayfarer  | Survey logged two discoveries.                                             |
| December 12 | Aurora    | Recovered equipment from a wreck.                                          |
| January 4   | Peregrine | Charted a new passage. Two other names in the log since we last signed it. |

[SystemHistory](../../src/Helm/ShipLog/SystemHistory.php) considers the
public log when the publisher runs. A month between reports earns a line
about the quiet log. A ship signing again after a month can notice other
signatures. Count distinct public names. A name does not establish a
unique pilot or even a unique hull. A delayed report establishes when
someone signed the log. It cannot tell us who is still here.

An empty log cannot establish a first arrival. Use the claim recorded at
transfer. History can enrich an eligible entry. It never earns a routine
transit a comment. Leave lifetime milestones and stories spanning several
expeditions for [further study](../../.plans/tasks/shiplog-09-explore-longer-system-histories.md).

### Captain voice

The pilot chooses Neutral, Grump, Hero or Scientist on their WordPress
profile. Neutral is the default. Save the choice at departure.

1. Pick the most significant event. A first recorded arrival always goes
   in the comment body so feed readers see it too.
2. Keep ordinary reports short. Give a setback a concrete detail. Let
   captains react to exceptional circumstances such as repeated power
   losses, an inaugural entry or a long silence.
3. Choose wording within that subject. Reusing an ordinary phrase is fine.
   A recent punchline should not displace the reason for the entry.

Write the permanent fiction in English. Every reader gets the same text
regardless of the worker’s locale. Translate the interface, captain choice
labels, summary counts and error messages as usual. See the
[reading test](../dev/ship-logs.md) for examples and limitations.

Two useful precedents are [Felt’s work on finding stories in event
sequences](https://mkremins.github.io/publications/Felt_SimpleStorySifter.pdf)
and [Valve’s use of specific responses with general fallbacks](https://www.gdcvault.com/play/1015528/Do-Say-The-Right-Thing).

A future WordPress AI Client adapter can implement `Narrator` and replace
the binding in the [provider](../../src/Helm/ShipLog/Provider.php). It
would need to check provider availability and reject invented details.
The publisher already falls back to procedural text for exceptions or
empty output. Generation runs before locking the jump for publication.
Keep player identity, destinations, route geometry, resource locations,
cargo and exact ship condition out of the prompt and public record.

### What to try next

Replay a few visits privately. Include a routine round trip, a failed
jump, a partial scan, a discovery after retries and a return to a
previously explored system. Check which visits stay silent before
comparing procedural and AI versions of the same stories. Read a whole
page of entries together to spot repetition. Measure model cost per
published entry before deciding how often to use it.

Check whether the delay is enough to protect passive detection. Even a
delayed entry identifies a ship that visited a particular system. Compare
what an RSS subscriber can infer with what a nearby pilot could detect.
