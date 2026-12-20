# System Scan balance trials

**The ACU found twice as many wrecks as the VRS** over a week of daily check-ins
with Epoch-S in Normal mode. It led in all 90 paired systems. The VRS still found
more than twice as many deposits as the ACU. The DSC led mineral discovery by 40%
over the VRS.

## What changed

Each row uses the [same 90 systems](baseline.md#how-to-interpret-the-sample). The
last three columns count mean wrecks located in seven days in normal mode with daily
check-ins. A discovery gives a lead. Salvage takes a separate action and another
pilot can get there first.

| Trial       | First wreck effort | Later efforts | ACU salvage work/hour |  VRS |  DSC |  ACU |
| ----------- | -----------------: | ------------- | --------------------: | ---: | ---: | ---: |
| Baseline    |                  8 | 12, 18, 24    |                   1.5 | 4.24 | 3.01 | 3.53 |
| First pass  |                 18 | 18, 24, 30    |                   2.0 | 2.89 | 1.89 | 3.21 |
| Second pass |                 18 | 24, 30, 36    |                   2.5 | 2.42 | 1.52 | 3.28 |
| ACU trial   |                 18 | 24, 30, 36    |                   3.0 | 2.42 | 1.52 | 4.04 |
| Selected    |                 18 | 24, 30, 36    |                   3.5 | 2.42 | 1.52 | 4.83 |

The first pass left both the VRS and ACU finding a wreck on 60 of 90 first charges.
Its weekly ACU advantage was only 11%. Raising ACU work and spacing out later wrecks
gave it a 35% lead in the second pass. At 3.0 its lead grew to 67%. The selected 3.5
rate gives the specialist a clear advantage without delaying the first wreck for VRS
or DSC pilots.

Keep the existing mineral rates, power curve, richness, stock sizes and equal
selection weight for each unknown active target and one new target. The battery
already limits ACU endurance to about half that of the VRS. Shared targets already
limit new equipment as more pilots arrive.

## The first charge

Each cell counts the systems where a full Epoch-S charge located a wreck. Across all
modes, 540 of 810 first charges found one, down from 810. Deposit counts, ore
quantities, powered time, power draw and core wear matched the baseline in all 2,430
scans.

| Sensor | Efficiency | Normal | Overdrive |
| ------ | ---------: | -----: | --------: |
| VRS    |      90/90 |  60/90 |     30/90 |
| DSC    |      60/90 |  30/90 |      0/90 |
| ACU    |      90/90 |  90/90 |     90/90 |

### Can the ACU finish the job?

A full 100 MJ Epoch-S powered the ACU for 11h 15m in a fresh system in normal mode.
In a separate run the pilot stopped at the first wreck and salvaged immediately. All
90 attempts recovered one component at a cost of 3 MJ. The pilot had no competitors
in this test.

| Wreck richness | First wreck | Battery at stop |
| -------------- | ----------: | --------------: |
| Rich           |      4h 10m |         70.9 MJ |
| Ordinary       |      5h 10m |         62.6 MJ |
| Sparse         |      6h 55m |         46.8 MJ |

If the pilot let the scan continue, 21 of 90 ships found a second wreck on that same
charge. The other ships carried work into the next charge. The third charge lasted
5h 13m and yielded a wreck in 54 of 90 systems. The scanner reached maximum draw
partway through that charge. Subsequent full charges lasted 4h 33m.

A VRS needed 14h 25m in a rich system and 18h in an ordinary one. In a sparse system
it needed 24 hours of work, about 36 minutes more than its battery allowed. The
pilot kept that work.

## Staying and recharging

These times include waiting for full recharge after each depletion checkpoint.
Energy is cumulative gross scan draw in MJ. Every pilot found a first wreck within
three charges. Second-wreck averages include only pilots who reached one in that
window. The last column measures powered time after the last find of either kind on
the first charge.

| Normal mode | First wreck |    MJ | Second wreck |    MJ | Reached second | Time after last find |
| ----------- | ----------: | ----: | -----------: | ----: | -------------: | -------------------: |
| VRS         |     22h 10m | 253.9 |      59h 27m | 654.8 |          40/90 |               1h 26m |
| DSC         |     36h 53m | 404.6 |            — |     — |           0/90 |               1h 18m |
| ACU         |      5h 25m |  94.1 |      24h 05m | 289.5 |          90/90 |               2h 27m |

Five of 2,430 scans ended with no find, down from seven. All five were third ACU
charges, three in overdrive and two in efficiency. All 90 interrupted VRS runs found
a deposit, stopped, completed a structural survey and resumed. They averaged 6.70
more deposits and 0.67 wrecks before depletion, then 3.28 deposits and 0.33 wrecks
after ten idle hours.

### One week at the same star

Each cell shows mean **deposits / wrecks**. Pilots left running scans alone and
started idle ships with available power at each check-in. The last column instead
waits for full recharge after every scan.

| Sensor |        Daily | Every 12 hours | At full recharge |
| ------ | -----------: | -------------: | ---------------: |
| VRS    | 24.72 / 2.42 |   31.48 / 3.06 |     31.29 / 3.06 |
| DSC    | 34.56 / 1.52 |   43.79 / 2.12 |     43.56 / 2.12 |
| ACU    |  9.59 / 4.83 |   13.86 / 6.86 |     13.94 / 6.90 |

With daily check-ins, both pilots started seven scans. The ACU scanned for 41.6
hours at 3.5 wreck study hours per hour, earning 145.5 hours of study. The VRS
scanned for 74.0 hours at 1.0, earning 74.0. Each restart used the pilot's saved
work and depth in that system.

On days four through seven, 163 of 360 ACU scans (45%) and 240 of 360 VRS scans
(67%) found no wreck. A pilot could advance the search across several charges before
seeing another wreck. These results assume a manual restart at each daily visit and
exclude time spent on salvage.

## Competition and late arrivals

In the original twelve-hour VRS trial, no pilot reached a wreck after tuning. Ore
recovery stayed the same. The follow-up trials let pilots check an ACU after twelve
hours or a VRS after twenty. Pilots attempted their first known wreck and first
deposit, if available. Rates below include all pilots and time through the last
recovery in each group. Each wreck held one component. Some ACU pilots located a
second wreck and left it untouched. The two component rates give supply created and
components recovered per pilot-hour, in that order.

| Trial   | Pilots | Pilots recovering a component | Components created / recovered per pilot-hour | Ore created per pilot-hour | Ore recovered per pilot-hour | Active deposits left per pilot |
| ------- | -----: | ----------------------------: | --------------------------------------------: | -------------------------: | ---------------------------: | -----------------------------: |
| ACU 12h |      1 |                          100% |                                 0.102 / 0.083 |                      10.45 |                         1.66 |                           2.29 |
| ACU 12h |      2 |                           74% |                                 0.075 / 0.062 |                       6.91 |                         1.64 |                           1.46 |
| ACU 12h |      5 |                           54% |                                 0.051 / 0.045 |                       4.46 |                         1.49 |                           0.82 |
| ACU 12h |     10 |                           39% |                                 0.037 / 0.032 |                       3.00 |                         1.28 |                           0.48 |
| VRS 20h |      1 |                           67% |                                 0.033 / 0.033 |                      18.34 |                         2.74 |                           5.59 |
| VRS 20h |      2 |                           51% |                                 0.025 / 0.025 |                      10.71 |                         2.03 |                           3.09 |
| VRS 20h |      5 |                           37% |                                 0.018 / 0.018 |                       5.71 |                         1.44 |                           1.53 |
| VRS 20h |     10 |                           26% |                                 0.013 / 0.013 |                       3.63 |                         1.06 |                           0.93 |

A new VRS pilot scanning for twenty hours averaged 6.60 deposits and 0.67 wrecks for
270.37 MJ. The sequence of discovery kinds and energy matched across fresh systems,
systems previously scanned by another pilot, and systems with that pilot's finds
marked spent. No spent key reappeared.

## Stay or move

Ten hours from full power, including travel over a known route. A pilot staying in
Sol starts their third charge and waits out any remaining time after depletion. The
destinations use their own seeded richness. Each cell gives the fraction of trials
finding a wreck.

| Sensor | Stay | Jump 1 LY | Jump 4 LY |
| ------ | ---: | --------: | --------: |
| VRS    |  44% |        0% |        0% |
| ACU    |  60% |      100% |       76% |

The ACU can make a short trip pay off within a single check-in window. The VRS
benefits from retained work. Longer flights also cost more core life.

## Core choices

Endurance in Efficiency mode is the best fit for an unattended week. Rapid in
Overdrive gets to the first wreck fastest. If the pilot checks once a day, the time
lost after each power failure costs Rapid most of that advantage. Standard costs
less core life per jump than Rapid and gets the same average weekly wreck count with
ACU in Normal mode.

The `cores` case ran ten fits in each of the same 90 systems. Each pilot started
with 100 MJ, checked daily, and restarted a stopped scan at check-in. These are
means over seven days. Starts include the first dispatch. Times are minutes since
that dispatch. Pilots searched alone and recovered nothing.

| Sensor | Core      | Mode       | First deposit (min) | First wreck (min) | Deposits | Wrecks | Starts |
| ------ | --------- | ---------- | ------------------: | ----------------: | -------: | -----: | -----: |
| ACU    | Endurance | Efficiency |                 295 |               540 |    18.10 |   9.08 |      1 |
| ACU    | Standard  | Normal     |                 182 |               325 |     9.59 |   4.83 |      7 |
| ACU    | Rapid     | Normal     |                 165 |               295 |     9.48 |   4.83 |      7 |
| ACU    | Rapid     | Overdrive  |                 127 |               228 |     6.84 |   3.39 |      7 |
| DSC    | Endurance | Efficiency |                 145 |             2,647 |    44.83 |   2.27 |      1 |
| DSC    | Standard  | Normal     |                  92 |             2,853 |    34.56 |   1.52 |      7 |
| DSC    | Rapid     | Normal     |                  83 |             1,887 |    38.84 |   1.89 |      6 |
| VRS    | Endurance | Efficiency |                 202 |             1,810 |    32.27 |   3.19 |      1 |
| VRS    | Standard  | Normal     |                 127 |             1,141 |    24.72 |   2.42 |      7 |
| VRS    | Rapid     | Normal     |                 117 |             1,028 |    27.99 |   2.64 |      6 |

Testing Endurance draw divisors of 2, 2.5 and 3 yielded 8.11, 9.08 and 9.90 wrecks
with ACU. The middle setting keeps the first wreck about nine hours away. With ACU
the core supplies the full 2.5 MJ/h draw, and wreck study falls from 2.19 to 1.55
hours per hour as depth rises.

With Rapid in Normal mode, depth multipliers of 2, 2.5 and 3 yielded 59.32, 38.84
and 28.30 deposits with DSC. At 2, Rapid beat Endurance over a week as well as on
the first find. At 3 it fell behind Standard with every sensor. The middle setting
preserves a reason to use each. More frequent restarts and time spent recovering
finds could shift the ranking.

## Replaying the measurements

Use the [balance case](README.md#combined-system-scan) for the weekly and
interrupted trials. Pass seeds in small groups. The seed names start with `scan-20-`
and use these suffixes, with inclusive ranges.

```text
0–62, 64, 67–73, 75, 78–80, 83, 85–86, 89–90, 93, 98, 101, 107–108,
112–113, 116–117, 128
```

The separate measurement driver advanced one checkpoint at a time for the charge
matrix, travel and weekly trials. The reusable case advanced directly between
check-ins and matched all 540 fixed-interval ship-weeks. The simulator uses
production actions, memory storage and ordered checkpoint resolution. Population
trials used simultaneous arrivals and one recovery target per kind. They do not
measure live database contention, market prices or staggered arrivals.

For a live Origin playtest use a fresh development database. The simulator loads the
product files on every run. WordPress keeps an existing product with the same slug
and version when seeding, so an old installation would still have the prior ACU rate
and lack the new core multipliers. Existing searches also retain their saved next
threshold.

The next question is whether players enjoy arriving in a fresh system with a VRS and
waiting more than twelve hours for a wreck. The ACU's reliable first find could also
favor repeated short trips. Check those patterns with real pilots before further
tuning.
