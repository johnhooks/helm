---
status: done
area: dev
priority: p1
depends_on:
    - actions-17-run-ship-actions-directly
---

# Configure the direct ship worker

## Problem

The [local cron wrapper](../../bin/run-lando-cron.sh) and
[installation guide](../../docs/getting-started.md) rely on the general queue for
ship progress. Removing the sweep without a replacement leaves offline ships waiting
indefinitely.

## Proposed solution

Run the direct command once a minute in standalone development and document the
equivalent system cron setup. Offer a supervised loop that invokes the same command
approximately every five seconds for hosts that want faster response. Use one ship
worker schedule per site. Retain the ordinary WordPress and Action Scheduler jobs
for other work.

Make each scheduled command report its own failures. A failed general job must leave
the ship poll runnable. A failed WordPress bootstrap must be visible to the
supervisor. Explain how to check process liveness and the last successful poll,
including on an idle site. Cover worker restart, overlap, log rotation and loading
the site's relay configuration in CLI.
