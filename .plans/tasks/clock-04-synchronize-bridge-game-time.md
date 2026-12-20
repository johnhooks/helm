---
status: done
area: ui
priority: p2
depends_on:
    - clock-03-expose-game-time-to-clients
---

# Synchronize Bridge views with game time

## Problem

The Bridge uses browser time in several places. A fast server clock could leave the
Timeline, map and power gauges showing different progress.

## Proposed solution

Use a shared client clock initialized from the server sample and advanced by elapsed
time. Recheck time after sleep or reconnect. Operators reload open tabs after
changing the speed. Check the map, Timeline, drafts, cargo and ship systems. Show
the active multiplier and distinguish game duration from real wait when accelerated.
Keep animations and network timers at normal speed.

Test two tabs, a direct Timeline visit and a reload during a running scan. A
countdown reaching zero still waits for authoritative server results. Verify the
normal-speed layout with the existing design guidance.

## Verification

1,408 browser unit tests and 59 Playwright checks passed. The route forecast shows
game and real duration at accelerated speed. Expired countdowns wait for server
confirmation. TypeScript and changed-file ESLint passed. Two-tab live verification
follows in CLOCK-06.
