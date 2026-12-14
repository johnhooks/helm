# Developer Getting Started

For deploying to a server, see [docs/getting-started.md](../getting-started.md). This doc is for contributors.

## Requirements

-   WordPress 6.9
-   PHP 8.1+, MySQL 5.7+ / MariaDB 10.4+
-   [Composer](https://getcomposer.org/), [WP-CLI](https://wp-cli.org/), [Bun](https://bun.sh/)
-   [slic](https://github.com/developer-toolbelt/slic) — for the PHP test suite

Use whatever local WordPress setup you prefer. The core contributors use Lando ([setup below](#local-development-with-lando)).

## Setup

Clone, symlink into `wp-content/plugins/helm/`, then:

```bash
composer install
composer strauss      # prefixes vendored deps (DI52, StellarWP Models) — required
bun install
bun run dev           # watch-mode frontend build
```

In another shell:

```bash
wp plugin activate helm
wp helm origin init
wp helm star seed
wp helm ship create --name="Aurora" --owner=1
```

Plugin activation creates the schema and seeds products + taxonomies; don't run `wp helm db migrate` or `wp helm product seed` unless you've changed the schema or `data/products/*.json`. See [docs/getting-started.md](../getting-started.md#initialize-the-game-world) for what each command does.

## Local Development with Lando

The repo ships a `.lando.yml` that provides Apache + PHP 8.1, MariaDB, Mailhog, and phpMyAdmin without installing PHP, Composer, or WP-CLI on the host. Optional but recommended.

```bash
cp .env.example .env
lando start
```

First start runs `bin/install-wp.sh` (via `post-start`), which downloads WordPress into `./tmp/wordpress/`, creates `wp-config.php`, installs WP at `https://helm.lndo.site`, runs `composer install && composer strauss`, and activates the plugin.

Admin login: `admin` / `password`. Mailhog at `mail.helm.lndo.site`, phpMyAdmin at `pma.helm.lndo.site`.

Prefix `wp` and `composer` commands with `lando ` — they run inside the appserver:

```bash
lando wp helm origin init
lando composer test:unit
```

Bun runs on the host, so `bun install` / `bun run dev` stay unprefixed.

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

The appserver runs a real cron daemon. Every minute, it runs due WordPress cron
jobs and one batch of the Action Scheduler queue through WP-CLI as `www-data`.
A file lock prevents overlapping cron invocations. `bin/install-wp.sh` sets
`DISABLE_WP_CRON` in the local WordPress configuration, so scheduling does not
rely on page loads. Action Scheduler may still process work on admin requests.

Cron is installed during `lando rebuild -y` and starts automatically whenever
the appserver container starts. Existing installations need one rebuild to add
it. No host crontab or separate worker service is required.

```bash
lando cron-run                       # run the same commands manually
lando wp cron event list             # inspect scheduled WordPress hooks
tail -f tmp/logs/cron.log             # timestamps, commands, and failures
```

The cron log is local and is not automatically rotated. Helm's structured game
logs remain in `tmp/logs/helm-*.log`. The cron process and log stop advancing
while Lando is stopped or the host sleeps.

Helm still checks due ship actions on its existing 60-second recurring schedule.
An every-minute cron removes dependence on traffic; it does not guarantee that
a checkpoint executes at its exact deadline. The minute boundary and Helm sweep
can still add latency. A more frequent game worker is separate work.

### If something breaks

-   `wp: not found` inside the container — `lando rebuild -y`, then `lando install-wp`.
-   Install incomplete — `lando install-wp` is idempotent.
-   Start over — `lando stop`, `rm -rf tmp/wordpress/`, `lando start`.

## Testing

### PHP (wp-browser via slic)

One-time slic setup:

```bash
cd ~/Projects && slic here && slic use helm
```

Then, from the plugin directory:

```bash
composer test                                   # PHPStan + PHPCS + Wpunit
composer test:unit                              # Wpunit only
slic run "Wpunit --filter ShipCommandTest"      # single test class
```

Rebuild Codeception actor classes after changing test helpers: `slic cc build`.

### JavaScript

```bash
bun run test            # Vitest
bun run test:e2e        # Playwright
```

## Linting

```bash
composer analyse        # PHPStan
composer lint           # PHPCS (WordPress coding standards)
bun run lint:js         # ESLint
bun run check-types     # TypeScript
```

All have `:fix` variants where applicable.

## Storybook

```bash
bun run storybook
```
