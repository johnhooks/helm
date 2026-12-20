---
status: done
area: dev
priority: p1
---

# Remove jump-triggered drive detection

## Problem

[DB-01](../database-failure-survey.md) forced a guaranteed detection. Failing the
receiver query or the observation insert in `DriveWatch::record()` left the sample
sealed without the observation. Repeating the same leg skipped it. A failed seal
insert also returned silently.

[Passive detection](../../docs/conflict.md#detection-rules) already depends on
catching a brief signal. If a receiver loses that signal, the ship slips past that
observer. The prototype lost readings without enough evidence to tell a database
error from an ordinary miss.

## Why we changed course

The original proposal put the jump and its observations in one transaction so a
worker retry could recover a lost reading. That made another pilot's sensor history
a condition of travel. A failed observation write could delay the jump or exhaust
its retries even when the ship had everything it needed to travel.

[The Universe Doesn't Wait](../../docs/vision.md#the-universe-doesnt-wait) gives us
a better way to handle that loss. The drive signal is brief. If a receiver loses the
reading, that pilot misses the signal. Retrying the jump to recover it would give
the observer another chance at the traveller's expense.

The prototype also decided who heard a jump at the instant of transfer. It rolled a
random delay for each ship at either endpoint. No receiver cycle, sensor choice or
listening time affected the reading.

## Resolution

Remove the watch from the jump resolver. Retire its private drive history, polling,
REST route and MCP ability. Omit the dedicated drive table on fresh installations.
Leave existing tables alone. Keep the jump log and the separate system discovery
observations, including saved ore and wreck readings.
[SCAN-27](scan-27-prototype-receiver-side-ship-scans.md) starts receiver-side design
after the database fixes.

## Verification

The WordPress jump, log and private discovery suites passed. On the rebuilt local
site, the retired route returned 404 and the drive ability was absent. The
exploration route still returned 200 and matched `helm/system-discoveries`. The
Bridge no longer requests drive history. No existing observation data was deleted.
