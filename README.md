# Helm

**A starship operating system built on WordPress.**

Yes, you read that correctly. No, we will not be taking questions at this time.

## What Is This

Helm is a slow, asynchronous space exploration game where WordPress is the game
server. Players are WordPress users. Ships are data. Actions take real time — scans
take hours, travel takes days. You check in between meetings, before bed, over
morning coffee. "What did my ship find?"

![Peregrine at Sol, scanning toward Tau Ceti among previously charted routes](docs/images/star-map.png)

Think: a quiet, patient space MMO for people who look at `wp_options` and see a
ship's navigational state.

If Eve Online and a WordPress plugin had a baby, and that baby was raised by the
Bobiverse books with Murderbot's enthusiasm for social interaction — that's roughly
the vibe. Except the baby runs on PHP 8.5 and runs a ship queue through WP-CLI.

We are aware this is ambitious. We are aware WordPress was designed for blog posts,
not interstellar economies. We consider this a feature, not a bug.

## The Lore (Briefly)

It's 2126. Turns out the topology of subspace maps precisely onto WordPress's hook
system. `do_action()` and `apply_filters()` aren't just function calls — they're
descriptions of how spacetime behaves when you push it hard enough.

The first warp drives were literally WordPress installations with expensive hardware
accelerators. The navigation system was a custom post type. When a committee tried
to rewrite the warp system in clean, modern code, the test ship disappeared and
never came back.

The universe, apparently, is a legacy codebase.

Warp-capable ships are called "jacks." You jack in via subspace FTL, and your ship
is your body — cameras for eyes, sensors for ears. When you disconnect, the AI crew
keeps working. "Shared hosting" means your ship is in a fleet. "Dedicated hosting"
means your own warp core. The jokes write themselves. The hosting companies became
empires and they _don't like being called megacorps_ but everyone calls them
megacorps anyway.

For the full story (it involves an intern, three energy drinks, and a
four-millimeter wormhole): see [docs/lore.md](docs/lore.md).

## Aboard Peregrine

Mira Vale just got back to Sol via Proxima Centauri, Barnard's Star and Wolf 359.
The blue lines on the map are routes she's charted. The purple rings mark the two
ends of the route she's looking for next.

One sweep down. Still no route to Tau Ceti. The timeline shows the odds on the next
check, the energy spent so far and how much life that last jump took off the core.

![Timeline showing the active Tau Ceti scan, the survey of Sol and the jump home](docs/images/timeline.png)

Peregrine has a DR-705 Boost drive. The core can only run it at 73%. Mira can
preview a different fit during the scan and swap parts from the hold once the ship
is idle.

![Meridian loadout showing Peregrine's ring drive, fitted modules and performance](docs/images/loadout.png)

[Fly this demo locally](docs/dev/getting-started.md#fly-peregrine). The screenshots
come from the Bridge with a seeded flight history.

## What It Actually Does (So Far)

-   **Ship systems** — self-contained domains (navigation, sensors, shields)
    accessed through a hardware abstraction layer called ShipLink
-   **Timestamp-based state** — ship state computed on demand from "last known
    value + elapsed time," not ticked
-   **Action processing** — async actions that validate, execute, and resolve over
    real time through a [WP-CLI worker](docs/getting-started.md#background-jobs)
-   **Procedural generation** — deterministic star systems from seeds, because the
    same seed should always produce the same universe
-   **An LCARS-inspired UI** — because if you're going to do this, you should
    _commit_
-   **Live updates** — the Bridge reads game state through REST and receives ship
    events through WordPress Heartbeat or an optional WebSocket relay
-   **A test suite** — we are reckless, not irresponsible

## The Tech

-   PHP 8.5+ / WordPress 7.2
-   TypeScript / React
-   Bun workspaces
-   Action Scheduler for star and planet generation
-   wp-browser and Slic 3 with Docker Compose for testing
-   Vitest + Playwright
-   An unreasonable amount of design documentation for a project at this stage

## Status

**This is a work in progress.** You can chart routes, jump between stars, survey
systems and refit a ship. A [System Scan](docs/system-scanning.md) searches for ore
and wrecks together until you stop it or run out of power. You can mine a deposit or
salvage equipment, but another pilot who finds the same site can get there first.

We're still tuning power consumption, scan times and the relative merits of bringing
a better navigation computer.

If this sounds interesting to you — if the phrase "space economy MMO on WordPress"
makes you smile instead of wince — pull up a chair. The devoted are always accepting
pull requests.

## Getting Started

-   [Pilot’s manual](docs/user/README.md) — chart a route, make a jump or
    [build your own autopilot](docs/user/autopilot.md).
-   [docs/getting-started.md](docs/getting-started.md) — installing Helm on a
    WordPress host and initializing a game world.
-   [docs/dev/getting-started.md](docs/dev/getting-started.md) — setting up a local
    development environment (including the Lando setup we use).

## License

GPL-2.0-or-later. Because warp drive is open source and you can't patent
faster-than-light travel.
