---
status: draft
area: dsp
priority: p2
depends_on:
    - db-03-stop-on-unreadable-ship-state
    - db-04-reject-failed-loadout-queries
    - db-05-preserve-drive-observations-on-failure
    - db-06-distinguish-navigation-database-failures
    - db-07-reject-unreadable-action-history-pages
    - db-08-report-event-stream-read-failures
---

# Prototype receiver-side ship scans

## Problem

A pilot watching a charging drive might catch a weak signal, get a
clearer reading on a later cycle or miss the ship entirely. The retired
[jump watch](db-05-preserve-drive-observations-on-failure.md) rolled at
transfer, so the receiver's timing and equipment had little bearing on
the result.

## Proposed solution

Start with a two-pilot simulator scenario after the database fixes.
Use the [passive and active design](../../docs/scanning.md#scan-types)
and [signature examples](../../docs/dev/dsp.md#signature-analysis-and-information-hierarchy)
to choose a few readable rules. Keep the first balance pass small.

-   Passive listening is quiet and runs on the receiver's cycle. Try a
    separate, powered Ship Scan for active pulses that another listener
    could hear. Keep ore, salvage and survey progress independent.
-   Give each cycle one opportunity to improve a reading while a drive is
    charging. A ship that leaves between samples can escape. Let the last
    reading age without confirming a departure or reconstructing missed
    samples. Rechecking the same cycle gives no extra roll or charge.
-   Compare two coarse indicators for drive amplitude and core output.
    Keep equipment names, pilot identity, exact position and route private.
-   Compare DSC for sustained listening, ACU for active pulses and VRS
    as a baseline. Try an adjustable active cycle. Compare attempts per
    hour, MJ per attempt and time to depletion. Faster attempts should
    cost more per reading. Try the [DSC Shield Mk II](../../docs/dev/crossovers.md)
    as a later bonus if the basic roles are distinct.

## Verification

Run the same encounters at two cycle lengths with identical initial
charge. Include a missed window, repeated listening, a late worker and a
failed reading. A failed reading should leave travel alone. Record which
signals the pilot could infer and the simplest balance worth testing in
[SCAN-22](scan-22-playtest-active-ship-detection.md). Leave production
storage, controls, combat and target locking for a later decision.
