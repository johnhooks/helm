---
status: draft
area: dsp
priority: p2
depends_on:
    - scan-27-prototype-receiver-side-ship-scans
---

# Playtest active ship detection and passive warning

## Problem

A pilot searching for other ships risks giving away their own presence.
Use the [receiver prototype](scan-27-prototype-receiver-side-ship-scans.md)
to test whether a miner can hear a hunter's sweep before the hunter
resolves the miner. The jump-triggered prototype was retired in
[DB-05](db-05-preserve-drive-observations-on-failure.md).

## Proposed solution

Play through the [Ship Scan proposal](../../docs/system-scanning.md#in-system-scan-lineup)
with a hunter and a miner in the same system. Use the existing
[DSP formulas](../../resources/packages/formulas/src/passive.ts) to compare
silent listening and an active search. Record each pilot's view over time.
Use the results to recommend a first playable detection rule.

## Acceptance criteria

-   Compare VRS, DSC and ACU in open space and with belt masking. Measure
    time to first warning, confidence, energy use and the hunter's exposure.
-   Show a missed sweep that the miner hears. Include a quiet system, a
    ship belonging to the observer and a third pilot outside the system.
    None should yield a false confirmed opponent.
-   Repeat with the miner starting, stopping and leaving between checkpoints.
    Delayed processing must respect the observation window. Replaying a
    sweep must not reroll detection or charge twice.
-   Show how a contact ages without confirming a departure or disclosing a
    pilot name, private ship ID, route or deposit. Leave exploration work,
    generated supply and permanent discoveries unchanged.
-   Recommend what a pilot can learn passively and what requires an active
    sweep. Record open decisions about timing, power and contact expiry.
    Combat and target locking are outside this playtest.
