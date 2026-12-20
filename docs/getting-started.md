# Getting Started

Installing and initializing Helm on a WordPress host. For local development, see
[docs/dev/getting-started.md](dev/getting-started.md).

## Requirements

-   WordPress 7.2
-   PHP 8.5+, MySQL 5.7+ / MariaDB 10.4+
-   [WP-CLI](https://wp-cli.org/) — initialization is CLI-only
-   [Composer](https://getcomposer.org/) and [Bun](https://bun.sh/) for source
    builds. The release ZIP includes the PHP dependencies and frontend bundles.

## Upgrade an existing installation

Back up WordPress and its database. Upgrade WordPress to 7.2 before moving the web
server, WP-CLI and background workers to PHP 8.5. Run `wp core update-db` and check
`wp core version` and `wp --info` before deploying the new plugin. Helm's schema and
saved actions are unchanged. Use the current patch releases and review these
minimums when a new WordPress series ships.

## Install

For a deployment ZIP, run `bun run release` in a clean checkout on a build machine
with PHP, Composer, Bun, rsync and zip. This replaces the checkout's `vendor/` and
`build/` directories. Install the ZIP from `release/` in WordPress and activate
Helm.

To build in place instead, put the repo in `wp-content/plugins/helm/` and run these
commands there.

```bash
composer install --no-dev --optimize-autoloader
composer strauss-release
bun install --frozen-lockfile
bun run build
wp plugin activate helm
```

Activation creates the custom tables, loads the products from `data/products/` and
registers the default taxonomy terms.

## Initialize the Game World

Initialize a fresh site once. Replace `pilot` with the login of an existing
WordPress user. A subscriber can fly a ship.

```bash
wp helm origin init
wp helm star seed
wp helm ship create --name="Aurora" --owner="$(wp user get pilot --field=ID)"
wp helm status
```

For a reproducible world, use `wp helm origin init production --seed=<secret>` in
place of the first command. Check that the status shows 4,060 star posts and a ship.
A fresh world can still report that planet generation hasn't started.

## Take the first flight

Open **Helm → Pilot’s manual** for the [flight guides](user/README.md). They ship
with the plugin. The [autopilot guide](user/autopilot.md) requires access to an MCP
server. Helm’s dedicated server is available on
[local installations](dev/abilities.md#local-mcp-server-lando).

Log in as the ship owner and open **Helm → Bridge** in WordPress admin. Find Proxima
Centauri on the map, choose **Scan Route** and confirm the draft. A scan takes time
and may need several sweeps. Open **Timeline** from the activity notice to see
progress and power use.

Turn on **Show routes** in **Viewport settings** to see discovered connections. Once
the route is charted, select the destination to plan a jump. **Loadout** shows the
fitted modules and any compatible spares in the hold.

WordPress Heartbeat delivers ship events by default. For a WebSocket relay, see
[Broadcasting](dev/broadcasting.md).

## Updating a source build

```bash
composer install --no-dev --optimize-autoloader
composer strauss-release
bun install --frozen-lockfile && bun run build
wp helm db migrate              # if the schema changed
wp helm product seed            # if data/products/ changed
```

Both migrate and product seed are idempotent.

## Background Jobs

Run `wp helm action run` as the site user, from the WordPress directory. Each
invocation checks the game table directly, handles up to four sets of 50 due actions
and exits. Game time continues while the worker is offline. Late checkpoints catch
up at their original times. Neither a browser nor a WebSocket server needs to be
running.

This unreleased version requires a fresh development database with `retry_at` on the
ship action table. There is no upgrade path for old development tables. Keep any
data you need before recreating a local site.

### Minute cron

Set the paths and environment for your host. Keep ordinary WordPress tasks and
Action Scheduler available for general jobs, including star and planet generation.
This wrapper reports failures and still runs each independent command.

```sh
#!/bin/sh
set -eu
cd /path/to/wordpress
status=0
/usr/local/bin/wp helm action run || status=$?
/usr/local/bin/wp cron event run --due-now || status=$?
/usr/local/bin/wp action-scheduler run --batches=1 || status=$?
exit "$status"
```

Make the wrapper executable and schedule it once a minute with an exclusive lock.
Allow up to one polling interval for a new deadline on an idle host.

```cron
* * * * * /usr/bin/flock -n /tmp/helm-cron.lock /path/to/run-helm-cron >> /path/to/cron.log 2>&1
```

After verifying the replacement cron, set `define('DISABLE_WP_CRON', true);` in
`wp-config.php`. Configure log ownership and rotation. Load relay credentials from
the same configuration as web requests. Cron starts with a minimal environment. See
[WordPress cron](https://developer.wordpress.org/plugins/cron/hooking-wp-cron-into-the-system-task-scheduler/)
and the [Action Scheduler CLI](https://actionscheduler.org/wp-cli/).

### Faster polling

For lower latency, move only the ship command out of minute cron. Run this loop
under a service supervisor configured to restart on failure. Give the site user a
writable location for the last successful poll.

```sh
#!/bin/sh
set -eu
cd /path/to/wordpress
while true
do
    /usr/local/bin/wp helm action run
    touch /path/to/last-successful-poll
    sleep 5
done
```

Check both the service state and the timestamp. A successful idle run is healthy. A
stopped service can leave a recent timestamp behind. Each poll boots a fresh
WordPress process and flushes committed events on shutdown.

### Accelerated local playtests

On a `local` or `development` WordPress site, check the Origin clock and set the
game speed before opening the Bridge. The default is 1×. All pilots on this site
share the setting, including offline pilots.

```sh
wp helm clock status
wp helm clock speed 60
```

Reload open Bridge tabs after every change. The speed is a whole number from 1
to 3600. At 60×, a five-minute scan cycle comes due in five real seconds. The next
worker poll processes it. Allow for WordPress startup and processing time in
addition to the sleep interval. To reduce that delay during testing, shorten the
worker sleep independently and restart the worker.

Run `wp helm clock speed 1` when finished and restore any worker interval you
changed. Game time continues from the current instant, retaining the elapsed game
time even after restarts. Existing orders keep their game deadlines. Worker leases,
technical retries and public log delays follow real time. See
[queue timing](dev/ship-actions.md#queue-timing).

### Diagnostics and recovery

-   `wp helm action stats` shows queue counts.
-   `wp helm action get <id>` includes the game deadline, claim time, attempt count
    and next technical retry. `wp helm action process --limit=10` processes one set
    of due actions for diagnostics and reports scheduled retries separately from
    successes and failures.
-   A worker that exits mid-claim leaves a five-minute lease. Another poll can
    reclaim the work after expiry. A failed checkpoint retries after 1, 2 and 5
    minutes. A fourth failure ends the action, preserves completed work, records a
    player-facing error and frees its ship. If the ship is locked, the worker
    retries cleanup every minute without repeating gameplay.
-   `wp helm action blocked` lists unreadable records that could not be loaded as
    actions. Inspect the server logs and repair the underlying data before
    `wp helm action resume <id>`. This only restores eligibility. A finished or
    failed action cannot be resumed.

The provided Lando configuration uses minute cron. See
[local background processing](dev/getting-started.md#background-processing).
