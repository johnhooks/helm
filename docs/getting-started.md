# Getting Started

Installing and initializing Helm on a WordPress host. For local development, see [docs/dev/getting-started.md](dev/getting-started.md).

## Requirements

-   WordPress 7.2
-   PHP 8.5+, MySQL 5.7+ / MariaDB 10.4+
-   [WP-CLI](https://wp-cli.org/) — initialization is CLI-only
-   [Composer](https://getcomposer.org/) and [Bun](https://bun.sh/) for source builds. The release ZIP includes the PHP dependencies and frontend bundles.

## Upgrade an existing installation

Back up WordPress and its database. Upgrade WordPress to 7.2 before moving
the web server, WP-CLI and background workers to PHP 8.5. Run
`wp core update-db` and check `wp core version` and `wp --info` before
deploying the new plugin. Helm's schema and saved actions are unchanged.
Use the current patch releases and review these minimums when a new
WordPress series ships.

## Install

For a deployment ZIP, run `bun run release` in a clean checkout on a build machine with PHP, Composer, Bun, rsync and zip. This replaces the checkout's `vendor/` and `build/` directories. Install the ZIP from `release/` in WordPress and activate Helm.

To build in place instead, put the repo in `wp-content/plugins/helm/` and run these commands there.

```bash
composer install --no-dev --optimize-autoloader
composer strauss-release
bun install --frozen-lockfile
bun run build
wp plugin activate helm
```

Activation creates the custom tables, loads the products from `data/products/` and registers the default taxonomy terms.

## Initialize the Game World

Initialize a fresh site once. Replace `pilot` with the login of an existing WordPress user. A subscriber can fly a ship.

```bash
wp helm origin init
wp helm star seed
wp helm ship create --name="Aurora" --owner="$(wp user get pilot --field=ID)"
wp helm status
```

For a reproducible world, use `wp helm origin init production --seed=<secret>` in place of the first command. Check that the status shows 4,060 star posts and a ship. A fresh world can still report that planet generation hasn't started.

## Take the first flight

Log in as the ship owner and open **Helm → Bridge** in WordPress admin. Find Proxima Centauri on the map, choose **Scan Route** and confirm the draft. A scan takes time and may need several sweeps. Open **Timeline** from the activity notice to see progress and power use.

Turn on **Show routes** in **Viewport settings** to see discovered connections. Once the route is charted, select the destination to plan a jump. **Loadout** shows the fitted modules and any compatible spares in the hold.

WordPress Heartbeat delivers ship events by default. For a WebSocket relay, see [Broadcasting](dev/broadcasting.md).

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

Helm uses Action Scheduler for async ship work. Configure a real server cron so
processing does not depend on page loads. Run it as the site's Unix user, with
absolute paths appropriate for the host:

Use a short wrapper such as `/path/to/run-helm-cron`, owned by the site user:

```sh
#!/bin/sh
set -eu
/path/to/php /path/to/wp --path=/path/to/wordpress cron event run --due-now
/path/to/php /path/to/wp --path=/path/to/wordpress action-scheduler run --batches=1
```

Make it executable and schedule it once per minute:

```cron
* * * * * /usr/bin/flock -n /tmp/helm-cron.lock /path/to/run-helm-cron >> /path/to/cron.log 2>&1
```

The shared lock covers both commands. The first runs normal WordPress scheduled
jobs. The second checks Action Scheduler directly, independent of its WP-Cron
trigger's due time. Use the host's actual PHP CLI and WP-CLI executable paths.
Load relay credentials through the same `wp-config.php` as web requests; PHP-FPM
environment settings are not automatically inherited by cron. Configure log
ownership and rotation on the host.

Set `define('DISABLE_WP_CRON', true);` in `wp-config.php` after installing and
verifying the replacement cron. Action Scheduler's claims protect queue work
when its normal runner also executes.

Helm's recurring ship-action sweep remains once per minute, so processing can
still lag a deadline by the cron and sweep intervals. This setup provides
traffic-independent scheduling rather than exact-time execution. See the
[WordPress cron guide](https://developer.wordpress.org/plugins/cron/hooking-wp-cron-into-the-system-task-scheduler/)
and [Action Scheduler CLI reference](https://actionscheduler.org/wp-cli/).

The provided Lando configuration installs and starts this cron setup inside the
appserver. See [local background processing](dev/getting-started.md#background-processing).
