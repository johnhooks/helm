---
status: done
area: dev
priority: p2
---

# Report failed event and cursor reads

## Problem

[DB-01](../database-failure-survey.md) found that a failed replay looked like an
idle channel. A failed latest-cursor query for a populated channel also returned
zero. Neither response signalled a failure.

## Proposed solution

Check both queries in `WpdbEventRepository`. Preserve a real empty channel and the
null aggregate for an empty stream. Follow the exception through `EventStream`,
initial Bridge configuration and Reverb publishing. Log the channel, operation and
cause. Keep the last valid client cursor on failure and allow replay after recovery.

Test replay and initial cursor reads independently with empty and populated
channels. Verify channel authorization, error reporting and recovery without
skipping events. Coordinate with
[BROADCAST-04](broadcast-04-handle-stale-event-cursors.md).

## Resolution

Bridge and Settings read the initial cursor before preloading ship state. A failed
lookup stops the page with HTTP 503 and a reload message. Starting at the latest
event on a later request could skip updates since the preload. An open page retains
its last confirmed cursor on replay failure.

WordPress tests cover an empty channel, a populated stream, a forbidden channel,
failure before the first Bridge preload and replay from a known cursor after
recovery.
