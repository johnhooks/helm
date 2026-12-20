---
status: draft
area: dev
priority: p1
---

# Treat a lost drive reading as a missed detection

## Problem

[DB-01](../database-failure-survey.md) forced a guaranteed detection.
Failing the receiver query or the observation insert in
`DriveWatch::record()` left the sample sealed without the observation.
Repeating the same leg skipped it. A failed seal insert also returned
silently.

[Passive detection](../../docs/conflict.md#detection-rules) already
depends on catching a brief signal. If a receiver loses that signal,
the ship slips past that observer. Today the server can lose the reading
without leaving enough evidence to tell a database error from an ordinary
miss.

## Why we changed course

The original proposal put the jump and its observations in one transaction
so a worker retry could recover a lost reading. That made another pilot's
sensor history a condition of travel. A failed observation write could
delay the jump or exhaust its retries even when the ship had everything
it needed to travel.

[The Universe Doesn't Wait](../../docs/vision.md#the-universe-doesnt-wait)
gives us a better way to handle that loss. The drive signal is brief.
If a receiver loses the reading, that pilot misses the signal. Retrying
the jump to recover it would give the observer another chance at the
traveller's expense.

## Proposed solution

Treat a lost reading as a missed detection. Let the jump stand and
continue sampling the other receivers when possible. If the receiver
list is unavailable, let that observation window pass. Keep the original
transfer time and eligibility.

Log the failing operation, cause, jump, leg and observer when known.
Ordinary misses and duplicate samples need no error report. The
[departure log](../../docs/ideas/public-star-pages.md) takes a similar
approach when scheduling fails.

This assumes the transfer itself succeeded. If the database rolled back
the transfer, the [existing checkpoint rules](../../docs/dev/database-locking.md#deadlocks-and-retries)
apply.

## Verification

-   Give two eligible receivers a guaranteed detection. Fail the first
    observation write. Check that the second pilot gets one reading,
    the first gets none and replay preserves that outcome.
-   Fail receiver lookup and sample recording separately. Compare
    position, charge, core wear and next deadline with a healthy jump.
    Check that the logs distinguish each failure from a genuine miss.
-   Verify that a rolled-back transfer leaves no observation.
