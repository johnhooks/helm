# Route Scanning: Search, Time, and Power

Route scanning examines the space toward a destination to discover what lies
between the ship and that destination. Discoveries reveal waypoints and
connections that form a navigable route.

This idea captures the intended behavior to guide mathematical experiments. It
is not a description of current production rules or a settled implementation
plan. The immediate goal is a small multiphase foundation we can build on.

## Practical Range

Route range should emerge from scanner performance, search difficulty, elapsed
time, and available power. The current implementation uses product range as a
performance scale and no longer rejects distant targets. Catalog range values
are not the intended final boundary.

A distant target can be attempted with an unsuitable configuration. Discovery
should remain possible, but may be impractically slow. The pilot can get lucky;
more often, the ship spends time and energy without finding a useful connection.
It may exhaust its power reserves before discovering anything.

We are searching intervening space, not resolving a signal emitted by a route.
Distance should increase the difficulty of examining that space. Signal
attenuation is not the premise for the route-discovery model.

If the interface presents a practical range, it should describe an explicit
time and discovery-probability target under stated power conditions. It should
not become another arbitrary targeting cutoff.

## Rules for the Foundation

-   Greater distance should generally require more time or energy for the same
    configuration and comparable search conditions.
-   Every valid target should retain a positive discovery opportunity. Low odds
    alone should not reject a scan or automatically stop its initial search.
-   Sustained scanning should build useful work. Missing a discovery should not
    erase that work.
-   Discovery remains uncertain. Accumulating work improves opportunity rather
    than promising completion at a fixed threshold.
-   Attempts consume power even when they produce no discovery.
-   An unsuitable configuration can spend its reserves and stop without a useful
    result. Partial discoveries remain useful outcomes when power runs out.
-   A configuration whose recharge sustains scanning can pay primarily in time.
    Energy exhaustion is not inevitable for every build.
-   Processing cadence must not change discovery odds or energy consumption for
    equivalent elapsed time and operating conditions. Watching the UI must not
    create extra opportunities.

## Candidate Multiphase Model

The starting candidate is a repeating sweep followed by a retune. A sweep
accumulates observations and develops discovery opportunity over time. Retuning
starts the next sweep while retaining some useful work.

Retuning can initially be an instantaneous boundary. A separate timed phase
needs a gameplay reason. Sweeps are mechanical periods, not necessarily server
processing intervals.

Acquisition rate, retained work, and the shape of discovery opportunity are
candidate levers. The exact equations, coefficients, and player control over
sweep duration remain open. We should first establish useful equipment behavior
with a fixed reference duration, then evaluate whether adjustable duration
creates a meaningful choice.

Pulses, nested oscillators, late decay, detection gates, and acquisition-dependent
power draw remain experiments. The foundation does not require all of them.

## Equipment Character

The exploration identities in [Sensors](../sensors.md) remain the starting point:

| Scanner | Exploration identity                                                             | What to evaluate in route experiments                                                                     |
| ------- | -------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| DSC     | Frontier scouting and distant route discovery                                    | Efficient sustained draw that makes long exploration searches affordable                                  |
| VRS     | General purpose                                                                  | Moderate draw and a compromise between exploration and in-system specialization                           |
| ACU     | Detailed system surveys, resource discovery, and eventual in-system PvP scanning | High active draw; useful but energy-expensive nearby route scans, and poor endurance for distant searches |

These are intended comparisons, not a settled ranking of acquisition rates or
retention values. ACU's faster system surveys do not automatically make it the
fastest route scanner. DSC's passive detection integration does not by itself
define route acquisition or retention.

The current route-completion timing spread is consistent with these roles. ACU
does not need to beat DSC at nearby route discovery: its intended advantages
belong to in-system scanning mechanics that have not yet been implemented.

The detection roles in [Scanning and Detection](../scanning.md) and
[DSP](../dev/dsp.md) provide related context, but route exploration needs its own
mapping. Low emissions do not automatically imply low electrical consumption.
Navigation skill and navigation equipment should also have explicit effects;
a generic capability multiplier would hide the choices we want to evaluate.

## Power and Configuration

Search difficulty, scanner effectiveness, and power draw should be independently
understandable. A harder search need not automatically draw more power per hour:
taking longer already makes it more expensive, and the current ramp adds higher
operating draw as time and target distance increase.

The basic power balance is core recharge minus scanner draw and other ship
loads, bounded by stored-power capacity. Recharge, capacity, initial charge,
and scanner draw determine endurance. They do not need to change discovery
probability directly to affect the chance of success before exhaustion.

Power curves should earn their complexity through useful decisions. The adopted
exponential ramp makes scan endurance depend on duration and target distance. Existing experimental
pulse peak draws cannot simply become continuous draws without reevaluating
energy consumption and core compatibility.

The intended price of a poor configuration is time and spent regenerating power,
including reserves needed for subsequent travel. Scanning does not need a new
resource or permanent core wear to create that price.

### Module-specific power draw

Production route scans use catalog base rates of DSC 6, VRS 12, and ACU
24 MJ/hour, scaled by intensity, power mode, and an exponential ramp. The ramp
increases with elapsed checkpoints and rises faster for more distant targets,
relative to effective sensor range. At the reference distance it doubles every
eight hours. It has no artificial draw cap. An attempt ends when the ship cannot
afford its next checkpoint. Retunes and discoveries do not reset the power ramp.

The draft card previews power draw and cumulative chance of the next connection
on a shared time axis, using the production backend rules. It assumes no earlier
discovery and unchanged settings. Scenario controls belong in Storybook or future
Holodeck comparison tools, not in the player's draft preview. The previous
constant-draw comparison has been removed.

Choose a reference core, starting reserve, navigation tier, and operating mode,
then evaluate these targets across several corridor seeds:

-   ACU should usually complete 0.5 ly and approximately 2.4 ly route scans, at a
    substantial net reserve cost. Its draw should exceed the reference ship's
    recharge enough for endurance to matter.
-   At 6.5 ly, ACU should usually run out of scanning power before completing the
    full route. A lucky early discovery or useful partial route remains possible.
-   DSC should sustain the longer searches required by an explorer, including
    distances at which the reference ACU configuration commonly exhausts power.
-   VRS should offer intermediate endurance and exploration capability.

Compare completed routes, partial discoveries, net reserve spent, remaining
energy, and time to exhaustion. Total energy consumed alone does not establish
a reserve cost because the core recharges during scanning. The initial rates and
reference configuration are documented in [sensor power roles](../sensors.md#module-power-roles).
Further tuning should evaluate the same outcomes. Better cores,
more initial charge, or different operating modes may change the practical limit.
Exhaustion stops scanning; it does not destroy the ship.

## Estimates and Experiments

Estimate the next discovery as a distribution, not a countdown. Useful outputs
include median discovery time, a later percentile, power endurance, and the
probability of discovery before exhaustion. Distinguish estimates that assume
unlimited power from outcomes the actual ship can sustain.

A next-connection estimate is not an estimate for completing the entire route.
Continued discovery depends on what happens to work, search difficulty, and
opportunity after each connection.

Use a repeatable matrix of nearby, moderate, and distant searches across
scanners, navigation capabilities, and cores. Include full and depleted starting
reserves and several corridor seeds. Measure:

-   Median and 90th-percentile first-discovery time.
-   Probability of discovery before exhaustion and within a stated time horizon.
-   Energy spent and reserves remaining at discovery.
-   Partial discoveries and remaining power during continued route scanning.

First agree on qualitative comparisons, then choose numerical balance targets.
A suitable exploration build should usually make useful discoveries within its
endurance. A poorly matched build should retain a lucky chance while often
spending its reserves. A generalist should remain useful without winning every
comparison. Exact probabilities and hours are not settled here.

## Questions to Resolve

-   How do distance and corridor characteristics translate into required search
    work without rewarding arbitrary route subdivision?
-   How do sensor accuracy, acquisition, retention, and navigation capabilities
    contribute without duplicating one another?
-   What happens to work and sweep timing after a connection is discovered?
-   Does opportunity diminish across discoveries, and what ends a continuing
    search besides arrival or power exhaustion?
-   Does player-selected sweep duration offer a tradeoff, or one best setting?
-   Are fixed scanner draws enough to create useful scanner/core combinations?
-   Which operating values are captured at launch, and which can change during
    scanning?

Stopping, cancellation, and restart retention need explicit policies. This idea
does not establish them from the presence of UI controls.

## Action Data Boundaries

Params describe scan intent and any chosen settings. Runtime state stores the
operating snapshot and execution information needed to resume: sweep timing,
accumulated work, and spending. Results retain discovery facts, a backend-recorded
launch distance for historical display, and the final stop outcome. Current search
source comes from the discovery records. Public paths, ID arrays, and progress
are calculated views rather than additional persisted copies.

The result's `discoveries` are connection history; sweep and retune phases
describe execution. They should not be conflated.

## Existing Work

-   [Accumulated route scan work task](../../.plans/tasks/nav-31-add-accumulated-route-scan-work.md)
    records earlier behavior goals and implementation requirements, including
    range rejection that differs from this direction.
-   [Envelopes, Sweeps, and the Decision Point](../plans/envelopes.md) explores
    sweeps, distance strain, power over time, and configuration decisions.
-   [Route scan work](../dev/route-scan-work.md) describes the current production
    equations and action contract.
-   [Ship configuration comparison](../../.plans/tasks/ship-02-add-ship-configuration-comparison.md)
    captures the deferred simulator feature for evaluating loadouts. Earlier route
    prototypes and their saved reports have been removed; their module power goals
    remain in this idea and the sensor documentation.

Existing documents contain different generations of design. The current sensor
and route-sweep documents describe regenerating-power scanning; older plans and
experiments may describe core-life costs or hard range rejection. Do not treat
every historical rule as a constraint on these experiments.
