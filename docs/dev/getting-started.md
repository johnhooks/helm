# Developer Getting Started

For deploying to a server, see [docs/getting-started.md](../getting-started.md).
This doc is for contributors.

## Requirements

-   WordPress 7.2
-   PHP 8.5+, MySQL 5.7+ / MariaDB 10.4+
-   [Composer](https://getcomposer.org/), [WP-CLI](https://wp-cli.org/),
    [Bun](https://bun.sh/)
-   Docker with Compose, Git and rsync for the PHP test suite

Use whatever local WordPress setup you prefer. The core contributors use Lando
([setup below](#local-development-with-lando)).

## Setup

For an existing WordPress site, clone or symlink the repo into
`wp-content/plugins/helm/`. Run these commands in the checkout. If you're using
Lando, skip to [Local development with Lando](#local-development-with-lando).

```bash
composer install
composer strauss      # prefixes vendored deps (DI52, StellarWP Models) — required
bun install
bun run dev           # watch-mode frontend build
```

In another shell, run these commands from the WordPress root. Replace `1` with the
intended pilot's WordPress user ID.

```bash
wp plugin activate helm
wp helm origin init
wp helm star seed
wp helm ship create --name="Aurora" --owner=1
```

Activation creates the tables and seeds the product and taxonomy catalogs. On a
local site you can [fly Peregrine](#fly-peregrine) instead of creating Aurora.

## Pilot’s manual

Edit the [Markdown guides](../user/README.md) and run `bun run manual`. Open
`build/manual/index.html` directly or choose **Helm > Pilot’s manual** in WordPress.
The manual works offline. Sites building the manual with navigation can set
`HELM_MANUAL_HOME` and `HELM_MANUAL_BRIDGE` to root-relative paths before the build.
The shared typography, colors and orbit mark are available to themes in
`build/public.css` under the `helm-public` class.

Add each new guide to `docs/user/README.md` in reading order. Use a single top-level
heading for its title and relative `.md` links between guides. The build checks
chapter links and heading anchors. `bun run dev` watches the guides and
`bun run build` generates the manual for the plugin ZIP.

## Local Development with Lando

The repo ships a `.lando.yml` that provides Apache + PHP 8.5, MariaDB, Mailhog, and
phpMyAdmin without installing PHP, Composer, or WP-CLI on the host. Optional but
recommended.

```bash
lando plugin-add @lando/php@1.13.0 @lando/wordpress@1.11.1
cp .env.example .env
lando start
```

First start runs `bin/install-wp.sh` (via `post-start`), which downloads WordPress
7.2 into `./tmp/wordpress/`, creates `wp-config.php`, installs WP at
`https://helm.lndo.site`, runs `composer install && composer strauss`, and activates
the plugin.

Every start disables automatic WordPress updates in the local `wp-config.php` with
`AUTOMATIC_UPDATER_DISABLED`. This covers core, plugins, themes and translations.
Helm's scheduled jobs continue to run. Existing sites keep their installed version.
To move an older local site to 7.2, run `lando wp core update --version=7.2` and
then `lando wp core update-db`. Run `lando rebuild -y` when the PHP version changes.
At startup Helm reruns Composer and Strauss when either Composer file changes or an
autoloader is missing.

Admin login: `admin` / `password`. Mailhog at `mail.helm.lndo.site`, phpMyAdmin at
`pma.helm.lndo.site`.

Lando activates Helm. The world and the frontend still need to be set up. On a fresh
site, run the following from the repository root.

```bash
lando wp helm origin init
lando wp helm star seed
lando wp helm ship create --name="Aurora" --owner=1
lando wp helm status
bun install --frozen-lockfile
bun run dev
```

Leave the Bun watcher running on the host and open
[the Bridge](https://helm.lndo.site/wp-admin/admin.php?page=helm) as the ship owner.
See [Take the first flight](../getting-started.md#take-the-first-flight) for your
first scan. Use `bun run build` for a one-time build.

### Fly Peregrine

To reproduce the [README flight](../../README.md#aboard-peregrine), run this after
seeding the stars. You can skip creating Aurora or keep her on the admin account.

```bash
lando wp eval-file /app/wp-content/plugins/helm/bin/seed-demo.php && \
    lando wp user reset-password mira --skip-email --show-password
```

Log in as `mira` with the generated password. Open **Helm → Bridge**. In **Viewport
settings**, choose **Sky**, large stars, **Show routes** and **Labels**. The
activity notice opens the timeline. In **Loadout**, choose **Lit** and drag the ship
to rotate it.

The [fixture](../../bin/fixtures/peregrine.php) equips Peregrine, charts routes and
flies a loop from Sol through Proxima Centauri, Barnard's Star and Wolf 359. The
command advances Helm's clock inside WP-CLI for the flight history. The last scan
toward Tau Ceti continues in real time. Waypoints and survey results can vary with
the Origin seed.

The script requires `WP_ENVIRONMENT_TYPE` set to `local` and a source checkout. It
refuses existing accounts. To replay on the same site, pass a fresh login after
`seed-demo.php` and use that login in the password command. On a non-Lando
installation, run `wp eval-file wp-content/plugins/helm/bin/seed-demo.php` from the
WordPress root.

### Local AI credentials

Copy `.env.example` to `.env` before starting Lando and set `OPENAI_API_KEY` there.
The ignored `.env` file is loaded through Lando's `env_file` configuration. Run
`lando rebuild -y` after changing it to refresh container environments. The cron
wrapper sources the same file because cron does not inherit container variables;
keep its contents shell-compatible. The file must be readable by the appserver's
`www-data` user. The official OpenAI connector reads the environment variable
directly, without a key in `wp-config.php` or the database.

Database resets and deleting `tmp/` preserve `.env`. The official OpenAI provider
plugin must still be installed and activated after a complete site reset. See
[Lando environment files](https://docs.lando.dev/config/env.html).

### Background processing

The appserver runs a real cron daemon. Every minute, it runs `wp helm action run`,
due WordPress cron jobs and one general Action Scheduler batch as `www-data`. A file
lock prevents overlapping cron invocations. `bin/install-wp.sh` sets
`DISABLE_WP_CRON` in the local WordPress configuration, so scheduling does not rely
on page loads. Action Scheduler may still process work on admin requests.

Cron is installed during `lando rebuild -y` and starts automatically whenever the
appserver container starts. Existing installations need one rebuild to add it. No
host crontab or separate worker service is required.

```bash
lando cron-run                       # run the same commands manually
lando wp cron event list             # inspect scheduled WordPress hooks
tail -f tmp/logs/cron.log             # timestamps, commands, and failures
```

The cron log is local and is not automatically rotated. Helm's structured game logs
remain in `tmp/logs/helm-*.log`. The cron process and log stop advancing while Lando
is stopped or the host sleeps.

Each ship poll reads due checkpoints directly. A newly due action can wait until the
next minute. For a supervised five-second loop and recovery commands, see
[background jobs](../getting-started.md#background-jobs).

### If something breaks

-   `wp: not found` inside the container — `lando rebuild -y`, then
    `lando install-wp`.
-   Install incomplete — `lando install-wp` is idempotent.
-   Removing `tmp/wordpress/` only clears local files. The Lando database holds the
    players, ships and action history.

## Testing

### PHP

After `composer install` and `composer strauss`, run the same tests as CI.

```bash
bin/test-wpunit
bin/test-wpunit Rest/NodesControllerTest.php
bin/test-wpunit --filter ShipCommandTest
```

The [Slic runner](testing.md) builds Codeception actors and starts WordPress 7.2 on
PHP 8.5 with disposable uploads and MariaDB storage. The wrapper uses published Slic
images and installs WordPress 7.2 before startup.

### JavaScript

```bash
bun run test            # Vitest
bun run test:e2e        # Playwright
```

## Linting

```bash
composer analyse        # PHPStan
composer lint           # PHPCS (PSR-12 and WordPress security checks)
bun run lint:js         # ESLint
bun run check-types     # TypeScript
```

All have `:fix` variants where applicable.

## Storybook

```bash
bun run storybook
```
