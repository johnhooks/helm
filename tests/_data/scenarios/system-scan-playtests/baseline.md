# System Scan balance baseline

Measured at `e33a826` for SCAN-20, before tuning. A discovery tells a pilot
where to look. The pilot still has to stop scanning and mine or salvage to
get anything into the hold.

**The ACU wins the race to the first wreck.** After six hours in normal
mode, the ACU had located a wreck in 60 of 90 systems. The VRS and DSC had found none.
By twelve hours the VRS had found a wreck in all 90 systems.
Every sensor in every mode found both a wreck and a deposit before its
first charge ran out, even in the sparsest profiles tested.

## What a pilot sees on the first charge

Means across the same 90 systems, starting with 100 MJ. Powered time ends
when the battery runs out. The reporting checkpoint can be up to five
minutes later. Gross energy includes the core's output during the scan.
Scanning consumed no core life.

| Sensor | Mode       | Powered time | First deposit | First wreck | Deposits | Wrecks | Gross MJ |
| ------ | ---------- | -----------: | ------------: | ----------: | -------: | -----: | -------: |
| VRS    | Efficiency |      40h 22m |        3h 02m |     11h 58m |     9.34 |   1.66 |    301.8 |
| DSC    | Efficiency |      40h 22m |        2h 10m |     17h 05m |    13.14 |   1.09 |    301.8 |
| ACU    | Efficiency |      21h 01m |        4h 18m |      8h 00m |     3.18 |   1.34 |    205.0 |
| VRS    | Normal     |      23h 24m |        2h 07m |      8h 22m |     7.70 |   1.34 |    334.1 |
| DSC    | Normal     |      23h 24m |        1h 32m |     11h 58m |    10.76 |   1.09 |    334.1 |
| ACU    | Normal     |      11h 15m |        3h 02m |      5h 37m |     2.29 |   1.09 |    212.6 |
| VRS    | Overdrive  |      12h 01m |        1h 38m |      6h 28m |     4.97 |   1.00 |    256.2 |
| DSC    | Overdrive  |      12h 01m |        1h 12m |      9h 13m |     7.07 |   1.00 |    256.2 |
| ACU    | Overdrive  |       5h 49m |        2h 22m |      4h 20m |     1.59 |   1.00 |    175.7 |

System richness shifted the VRS first wreck from 6h 25m to 10h 40m in
normal mode. Mineral richness independently shifted average deposits from
9.60 to 5.90. Each extreme covers 30 systems.

The ACU spent about as much energy reaching its first wreck as the VRS.
Only eight ACU runs yielded a second wreck on the first charge. The figures
for a second wreck below include only pilots who found one. Energy and time
are cumulative from dispatch.

| Normal mode | MJ to first deposit | MJ to first wreck | Second wreck | Time to second | MJ to second | Mean time scanning after last find of either kind |
| ----------- | ------------------: | ----------------: | -----------: | -------------: | -----------: | ------------------------------------------------: |
| VRS         |                21.8 |              95.0 |        31/90 |        19h 19m |        259.3 |                                            1h 25m |
| DSC         |                15.6 |             144.1 |         8/90 |        22h 55m |        324.5 |                                            1h 13m |
| ACU         |                50.7 |              97.7 |         8/90 |        10h 40m |        199.6 |                                            2h 50m |

## Staying in one system

Search depth persists across charges. Power draw doubles by 24 hours of
reference work and then stops rising. A pilot can carry unfinished work
into the next scan, so individual charges can vary considerably.

| Normal mode | Second charge deposits | Second charge with a wreck | Third charge powered time | Third charge deposits | Third charge with a wreck |
| ----------- | ---------------------: | -------------------------: | ------------------------: | --------------------: | ------------------------: |
| VRS         |                   3.34 |                        60% |                   10h 00m |                  3.41 |                       54% |
| DSC         |                   4.86 |                        26% |                   10h 00m |                  4.53 |                       31% |
| ACU         |                   1.66 |                        57% |                    5h 13m |                  1.41 |                       37% |

Seven of 2,430 scans ended without a find. All seven were the ACU's third
charge in overdrive, or 7.8% of that group. Its second charge found a wreck
in just 8 of 90 systems.

### What a week of checking in buys

Each cell gives average **deposits / wrecks** found in seven days in normal
mode. Pilots stayed in one system and spent no time on recovery. At a fixed
check-in they left running scans alone and restarted idle ships with whatever
power was available. The last column models a pilot who always waits for
full power and restarts immediately then.

| Sensor |        Daily | Every 12 hours | At full recharge |
| ------ | -----------: | -------------: | ---------------: |
| VRS    | 24.72 / 4.24 |   31.48 / 5.42 |     31.29 / 5.42 |
| DSC    | 34.56 / 3.01 |   43.79 / 3.63 |     43.56 / 3.63 |
| ACU    |  9.59 / 3.53 |   13.86 / 5.04 |     13.94 / 5.04 |

For daily check-ins the ACU tied the VRS on wrecks in 31 systems and
trailed in 59. At twelve-hour intervals it tied in 56 and trailed in 34.
The ACU spent 59 hours scanning that week against 94 for the VRS. A pilot
who checks in at exactly 24 hours with the VRS has only 5.94 MJ back after
the first scan and gets about 40 minutes out of the next one.

## What happens when other pilots arrive

Each pilot ran a normal VRS for twelve hours, then attempted to salvage
their first wreck and mine their first deposit. All pilots found one wreck
and about four deposits each. Several pilots could find the same target.
No knowledge was granted. Values below are per pilot.

| Pilots in system | Unique deposits created | Unique wrecks created | Ore recovered | Pilots with no component | Deposits still active |
| ---------------- | ----------------------: | --------------------: | ------------: | -----------------------: | --------------------: |
| 1                |                    3.94 |                  1.00 |         55.16 |                       0% |                  2.94 |
| 2                |                    2.49 |                  0.74 |         40.71 |                      26% |                  1.74 |
| 5                |                    1.41 |                  0.54 |         29.01 |                      46% |                  0.89 |
| 10               |                    0.92 |                  0.39 |         21.41 |                      61% |                  0.54 |

Ten pilots together found an average of 3.9 distinct wrecks. They recovered
all 3.9 components. Only 2.7% of mining attempts returned no ore, since a
deposit can be shared across multiple mining cycles.

Supply and recovery per pilot-hour include scanning and time until the
last ship in the group finished recovery, about 12h 07m in total. Each
generated wreck in this sample held one component.

| Pilots | Ore created | Ore recovered | Components created | Components recovered |
| ------ | ----------: | ------------: | -----------------: | -------------------: |
| 1      |       18.10 |          4.55 |              0.083 |                0.083 |
| 2      |       11.53 |          3.36 |              0.062 |                0.062 |
| 5      |        6.54 |          2.40 |              0.044 |                0.044 |
| 10     |        4.26 |          1.77 |              0.032 |                0.032 |

**A late arrival paid no penalty for depleted targets.** A new pilot ran
the same twelve-hour search in a fresh system, after another pilot's
twelve-hour search, and with that pilot's finds marked depleted or stripped.
The number and sequence of discovery kinds matched in every paired run,
averaging 4.01 deposits, one wreck and 143.25 MJ. With the previous finds
still active, 2.79 deposits and 51% of wrecks were shared on average.
No spent target reappeared.

## Stay or jump

A fully charged VRS pilot has ten hours. Staying means starting the third
scan in Sol. The alternatives start with a known route to a fresh system
and include the jump in the ten hours. The battery was full on arrival.

| Choice    | Scan time | Deposits | Chance of a wreck in sample | Jump MJ | Core life spent |
| --------- | --------: | -------: | --------------------------: | ------: | --------------: |
| Stay      |       10h |     3.41 |                         54% |       0 |               0 |
| Jump 1 LY |        9h |     2.99 |                         76% |       5 |               1 |
| Jump 4 LY |        6h |     1.98 |                          0% |      20 |               4 |

Six hours falls short of even the richest system's first VRS wreck.
These trials exclude route discovery and cargo. The destinations used
their own seeded richness, so these percentages describe this sample.

## How to interpret the sample

-   Reproduced the [single-seed playtests](README.md#combined-system-scan)
    with the production handlers, simulated clock and in-memory repositories.
    The larger experiments used a separate measurement driver. No live
    player data, MCP calls or database concurrency were involved.
-   Used Sol with the first ten Origin seeds per pair of mineral and wreck
    multipliers (0.75, 1, 1.25), testing `scan-20-0` through `scan-20-128` in
    order. Equal weighting makes profiles comparable. It does not estimate
    where players will congregate.
-   One ship per pilot, Epoch-S, Mk I sensors. Paired comparisons used the
    same pilot ID. The charge matrix covers 90 seeds × 3 sensors × 3 modes
    × 3 consecutive charges. The check-in trials cover 810 ship-weeks.
-   Competition covers 360 groups and 1,620 pilot runs. The simulator breaks
    ties in processing order. Pilots all started together and chose the first
    target. Staggered arrivals, recovery immediately after detection, trading
    and different target choices could change the outcome.

## Decisions before tuning

1. Should the ACU reward a pilot who stops early to salvage, or also bring
   home more wreck leads over a week of checking in daily?
2. Should a full first charge in a sparse system reliably reveal a wreck
   even with a mineral specialist?
3. Should pilots compete mainly by getting to a wreck first, given how
   sharply component recovery drops as a system fills up?
