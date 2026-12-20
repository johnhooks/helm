---
status: done
area: testing
priority: p1
depends_on:
    - actions-24-connect-playtests-to-ship-diagnostics
---

# Verify ship diagnostic isolation and overhead

## Problem

A diagnostic failure, extra query or change to timing could distort the game we are
trying to measure.

## Proposed solution

Compare equivalent scheduled scenarios at 1× and 600×, with diagnostics off and on.
Verify query parity, private data boundaries, retries, catch-up, buffered output,
projection and sink failure isolation, no duplicate charges or awards, and detached
simulation. Measure log volume and execution cost and record limitations. Run final
checks and confirm integration on the delivered revision.

Follow the [ship action diagnostics milestone](../ship-action-diagnostics.md) and
the [design proposal](../../docs/ideas/ship-action-diagnostics.md).

## Verification

Ran the WordPress suite with ordinary and detailed logging separately. Both passed
1,236 tests and 13,309 assertions. Passed 1,409 JavaScript tests, nine site tests,
PHPStan, PHPCS, TypeScript, JavaScript and Markdown lint, the build, site health and
browser checks. Webpack retained bundle-size warnings. Controlled replay used 44
queries per pair with identical outcomes, including a throwing sink. See the
operator guide for the local timing sample.
