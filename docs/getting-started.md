# Getting Started

Installing and initializing Helm on a WordPress host. For local development, see [docs/dev/getting-started.md](dev/getting-started.md).

## Requirements

-   WordPress 7.2
-   PHP 8.5+, MySQL 5.7+ / MariaDB 10.4+
-   [WP-CLI](https://wp-cli.org/) — initialization is CLI-only
-   [Composer](https://getcomposer.org/) and [Bun](https://bun.sh/) if you're building from source (not needed if you deploy a pre-built artifact with `vendor/` and `build/` included)

## Upgrade an existing installation

Back up WordPress and its database. Upgrade WordPress to 7.2 before moving
the web server, WP-CLI and background workers to PHP 8.5. Run
`wp core update-db` and check `wp core version` and `wp --info` before
deploying the new plugin. Helm's schema and saved actions are unchanged.
Use the current patch releases and review these minimums when a new
WordPress series ships.

## Install

Place the repo at `wp-content/plugins/helm/`, then from that directory:

```bash
composer install --no-dev --optimize-autoloader
composer strauss      # prefixes vendored deps (DI52, StellarWP Models) — required
bun install && bun run build
wp plugin activate helm
```

Activation creates the custom tables and seeds the product + taxonomy catalogs from `data/*.json`.

## Initialize the Game World

Run in order:

```bash
wp helm origin init                               # set master seed (one-time)
wp helm star seed                                 # ~4k stars from the HYG catalog
wp helm ship create --name="Aurora" --owner=1     # first ship (no UI yet)
wp helm status                                    # sanity check
```

For reproducible worlds, pass an explicit seed: `wp helm origin init production --seed=<secret>`.

`wp helm db migrate` and `wp helm product seed` are run by the activation hook, so they're not needed on first install — only after upgrades that change the schema or `data/products/*.json`.

## Upgrades

```bash
composer install --no-dev --optimize-autoloader
composer strauss
bun install && bun run build    # if the frontend changed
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
