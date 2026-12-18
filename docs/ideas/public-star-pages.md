# Public star pages and ship logs

Someone visits Origin, picks Proxima Centauri on the map and reads about
a ship that spent three days there trying to chart a route. They pick a
fainter star nearby. The map glides over to it. Only one ship has signed
the log, twice, six months apart.

You can spend an evening exploring Helm this way before you have a ship
of your own.

This proposal revisits the [WordPress discovery and guestbook idea](wp-native-discovery.md).
Give every star a public page from day one. Let the history of visits
accumulate as pilots play. A star with an empty log is worth finding too.

## A page for every star

Open a star’s permalink and the map starts centered on that star. Beside
it, show the common name, catalog designation, spectral class and distance
from Sol. Below the map, show the system log, newest entries first. Keep
**Enter the Bridge** available to someone who wants to fly there.

At Sol, a reader might page through dozens of departures. At a quiet star,
show “No visits recorded yet.” An empty log alone can’t tell us whether
someone has been there, especially on an Origin that started recording
visits partway through a game.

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

## Proposed departure logs

Automatic entries and AI narration are still open design work.

Treat a visit as the time between arrival and departure. A pilot might
scan, survey, mine, wait overnight and try again. Gather those actions
into one short account when the ship leaves. Publish it as a WordPress
comment on the star the ship **left**.

> **Peregrine · Proxima Centauri · Stardate 2147.083**
>
> Three days here. Two sweeps came back empty. On the third we finally
> charted a way out. I’d already put the kettle on for a fourth.

The ship name and date come from the game. An optional AI integration
could write the prose in a consistent voice for each ship. Give it a
summary of public events from the visit. Keep private routes, destinations,
resource locations, cargo and exact ship condition out of the prompt and
the published record. A colorful log should still be true to what happened.

Anyone can read the comments or subscribe to a star’s comment feed.
Someone following a remote system could hear from Peregrine again months
later. Start with ship entries only. If pilots can also write their own
notes, the earlier guestbook rule is worth keeping. A pilot must have a
ship in the system to post there.

## What counts as leaving?

Use a confirmed departure. A rejected jump order should leave the visit
open. The [jump resolver](../../src/Helm/ShipLink/Actions/Jump/Resolver.php)
records each successful leg, and a journey can end early. Consider a ship
traveling from A through B to C. If it passes straight through B, should
it leave a log there? If it runs short of power at B and stays to recharge,
that sounds like a visit.

Record the visit once and write the entry in the background. Retrying
generation should never post a second comment or hold up the ship. If AI
is unavailable, a dated line recording the visit would still give the
next reader something to find.

## What to try first

Start with two linked star pages, a busy log and a quiet one. Try moving
between them, opening a shared link and using Back on a phone. Does flying
between pages feel natural? Can you read an entry without losing your
place on the map?

Then try a few real visit histories with an inexpensive model. Compare a
log for every departure with short factual entries for routine stops and
longer stories for unusual visits. At two departures per day, 1,000 active
pilots would produce about 60,000 comments in a month. Measure the cost
per entry and see how many are worth reading before deciding on a budget.

One question matters even for a small game. Should a departure appear
immediately? A public timestamp and a ship name can tell another pilot a
great deal, even if the log never mentions where the ship went.
