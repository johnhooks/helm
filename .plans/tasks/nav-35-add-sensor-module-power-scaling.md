---
status: done
area: navigation
priority: p2
---

# Add sensor module power scaling

## Problem

Route scans currently draw the same base power for every sensor module. Range
and accuracy affect discovery timing, but power draw does not yet support DSC's
sustained exploration role, VRS's balanced role, or ACU's demanding focused work.
The intended endurance differences are documented but remain unimplemented.

## Proposed solution

Give each sensor product a base route-scanning draw in MJ/hour. Use the existing
sensor product `rate` field, currently unused, and expose its meaning through the
sensor system. Replace the fixed base draw in production scan rules with this
catalog value, preserving the current scaling:

```text
draw/hour = module base draw × intensity² × mode output²
            × 2^(elapsed hours × original distance / effective sensor range / 8)
checkpoint cost = draw/hour × cycleSeconds / 3600
```

Choose low draw for DSC, moderate draw for VRS, and high draw for ACU. Preserve
the current discovery model. Distance already increases search time and therefore
total energy use. The adopted exponential ramp also raises draw over time, faster
for more distant targets. Keep targeting unrestricted and stop at an unaffordable
checkpoint. Do not cap the draw artificially.

Capture calculated draw in the existing runtime `powerPerHour` field. Keep the
scheduled checkpoint's committed values and apply equipment or mode changes to
following checkpoints. Reuse existing resource charging, spending, and public
cost projections without adding action params, runtime fields, or stored results.
Keep survey and future PvP scanning costs separate from this route-specific rate.

## Balance and verification

Select and document a reference core, navigation module, capacity, starting
charge, intensity, and power mode before choosing draw values. Use production
simulation across multiple seeds and corridors at 0.5, approximately 2.4, and
6.5 ly. Compare full-route completion rates, partial discoveries, exhaustion,
energy spent, reserves, and elapsed time. Separate failed-attempt durations from
successful completion times.

For the reference ship, ACU nearby routes should be useful but consume substantial
reserves, while 6.5 ly searches should usually exhaust power before completing.
Agree on target completion probabilities during tuning. Lucky discoveries remain
possible, and stronger supporting configurations may sustain ACU longer. Account
for recharge explicitly; initially affordable draw can rise beyond recharge.

Verify catalog rates reach the production rules, scheduled draw remains committed,
and checkpoint cost and public spending agree with actual charges. Update catalog
field documentation and mark the module power goal implemented only after tuning
supports the agreed outcomes.

Use the existing simulator for initial evaluation. The deferred
[ship configuration comparison](ship-02-add-ship-configuration-comparison.md) task
provides reusable comparison tooling; it is not a prerequisite for this change.
Do not restore standalone experiment scripts or committed balance reports.

See the [sensor power roles](../../docs/sensors.md#module-power-roles)
and [scanning idea](../../docs/ideas/route-scanning.md) for the intended roles.

## Implementation

Catalog base rates are DSC 6, VRS 12, and ACU 24 MJ/hour. The reference ship uses
Epoch-S, tier-3 navigation, 100 MJ capacity and starting charge, normal intensity,
and normal power mode. The initial target is majority completion for ACU at
0.5 and approximately 2.4 ly, and majority exhaustion at 6.5 ly. Production
simulation across three corridor seeds and 90 trials per module/distance supports
those targets. Exact probabilities remain balance estimates rather than promises.

Sensor rates use the existing product column and the existing runtime snapshot.
The development initializer fills missing catalog rates without replacing product
IDs or inventory. Tests cover catalog values, module/intensity/mode scaling,
public costs, actual power charges, and changing sensors between checkpoints.

The adopted rule ramps exponentially from the action creation time. Retunes and
discoveries do not reset its clock. The real draft card consumes a read-only
backend forecast, sharing checkpoint rules and power accounting. Cumulative chance
means the next connection by that time. The shared chart uses LCARS tones, a
forecast-specific timeline, and hover/tap identification. Scenario selection is
outside the card in Storybook; the constant-profile branch has been removed.
