---
name: helm-test
description:
    Use when the user wants to run, choose, or interpret Helm test and check
    commands across the PHP, JavaScript, TypeScript, or Playwright toolchains.
---

# Running Tests and Checks

Helm has parallel PHP and JS toolchains. PHP runs under WordPress via Slic 3 and
Docker Compose. JS runs directly via Vitest and Playwright.

## PHP

Run Codeception through wp-browser with `bin/test-wpunit`. This builds the actors
and runs the plugin on WordPress 7.2 and PHP 8.5 with a disposable database. Run
`composer install` and `composer strauss` first. The runner uses the published Slic
PHP 8.5 images and rsync to isolate the test checkout.

Pass a path relative to `tests/Wpunit/`, optionally followed by a test method, or
any Codeception run options.

```bash
bin/test-wpunit
bin/test-wpunit ShipLink
bin/test-wpunit Navigation/ScanInputTest.php
bin/test-wpunit --filter=test_scan_stats
bin/test-wpunit --group=slow
bin/test-wpunit --debug
```

### PHP static analysis and linting

```bash
composer analyse   # PHPStan
composer lint      # PHPCS
composer lint:fix  # PHPCBF (auto-fix)
```

These run PHP binaries directly with no Docker dependency, so they work anywhere
Composer is installed.

## JavaScript and TypeScript

```bash
bun run test          # Vitest unit tests
bun run test:watch    # Vitest watch mode
bun run check-types   # tsc --noEmit
bun run lint:js       # ESLint
bun run lint:fix      # ESLint auto-fix
```

## End-to-End

Playwright runs against a Vite dev server. It does not need a running WordPress
instance.

```bash
bun run test:e2e         # headless
bun run test:e2e:ui      # interactive UI
bun run test:e2e:headed  # headed browser
bun run test:e2e:debug   # Playwright inspector
bun run test:e2e:report  # open last report
```

## Full Check Before Commit

Run PHP static checks, PHP unit tests, then JS checks and unit tests:

```bash
composer analyse && composer lint && bin/test-wpunit && bun run check-types && bun run lint:js && bun run test
```

Run Playwright separately when UI behavior changed.
