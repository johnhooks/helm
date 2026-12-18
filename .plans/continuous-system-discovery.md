# Keep resource and salvage searches productive

Planned on `feat/continuous-system-discovery` under
[SCAN-10](tasks/scan-10-fix-focused-scan-progression.md).
Start from the [playable prototype](system-discoveries.md) and the
[continuing discovery proposal](../docs/ideas/system-discoveries.md#continuing-discovery-in-an-old-system).

## The flight to prove

On day 100, Mira knows 50 deposits in Sol. Only five still contain ore.
Elias arrives with no knowledge of them. His first successful resource
search can reveal one of those five or uncover a new deposit. Nobody
has to work through the 45 depleted deposits.

Elias uncovers a new deposit of 100 units. Mira cannot see it until her
own search finds it. Elias leaves Sol. Mira mines 30 units. Both pilots
can now read 70 remaining in the Bridge and through MCP. Neither learns
who mined it. Their earlier scan results still describe the original find.
When the deposit runs dry both see zero. A third pilot never learns of it.

Repeat with every deposit empty and every wreck stripped. Further effort
can still reveal new ore and new wrecks. Each recovered module has a
single owner. Changing ships, restarting a scan or replaying a checkpoint
never refills a deposit or replaces transferred equipment.

## Rules to preserve

-   Structural surveys still finish. Resource and salvage searches have
    no final object. A pilot may spend time searching without a find,
    run out of power, recharge and resume.
-   Effort belongs to the pilot, system and focus. Pilot progress is
    independent of how many objects the world has generated. All ships
    owned by one pilot share the same discoveries.
-   Shared objects have stable identities and finite contents. Existing
    active objects can be discovered independently. Generate additional
    objects on demand without enumerating an infinite catalog.
-   Keep private knowledge separate from current supply. Return current
    reserves on each authorized read, including remote reads. Preserve
    historical observations, including those shown in the Timeline.
-   Use the same game rules in WordPress and the simulator. Keep the
    Bridge and `helm/system-discoveries` consistent. No new gameplay CLI.
-   Use clean test databases and rebuild the local Helm Stack for schema
    changes. No legacy migrations or backfills.

## Delivery and effort

Estimate for one developer familiar with Helm, including review and tests.
The ranges cover an initial playable balance pass. Longer economy
playtests and unattended real-time waits are outside the estimate.

| Work | Tasks | Engineering days |
| --- | --- | --- |
| Search rules and deterministic content | [SCAN-13](tasks/scan-13-define-focused-search-progression.md), [SCAN-14](tasks/scan-14-generate-repeatable-system-finds.md) | 2–3 |
| Active supply, scan checkpoints and contention | [SCAN-15](tasks/scan-15-track-active-system-supply.md), [SCAN-16](tasks/scan-16-resolve-continuous-focused-searches.md), [SCAN-17](tasks/scan-17-verify-concurrent-discovery-and-recovery.md) | 3–5 |
| Current reserves through REST, MCP and Bridge | [SCAN-18](tasks/scan-18-expose-known-deposit-reserves.md), [SCAN-19](tasks/scan-19-show-current-deposit-reserves.md) | 2–3 |
| Balance and multiplayer verification | [SCAN-20](tasks/scan-20-balance-continued-system-searches.md), [SCAN-21](tasks/scan-21-verify-day-100-discovery.md) | 2–4 |
| **Total** | **Nine tasks** | **9–15** |

Start with SCAN-13. The first playable checkpoint is SCAN-16, when a
resumed search can make a second find. SCAN-18 can use the existing
deposit records independently of the new generator. Close SCAN-10 after
SCAN-21 records the results of the flight above.

## Decisions to test

How often should a find reveal existing supply versus create new supply?
Compare sparse and rich systems under different player counts. Measure
whether extra pilots create too much ore or equipment. The example density
ranges in the proposal are hypotheses. Avoid rewarding an unused alternate
account with a guaranteed new deposit.

The current power draw doubles every 24 hours of retained study. Compare
ways to keep power failure meaningful without permanently pricing a pilot
out of a focus. Measure total work, energy and time per useful discovery
over repeated charges. Keep route scanning and navigation costs unchanged.

## Boundaries

Keep existing mining batch rules and prepaid cycles. Cargo sizing belongs
to [SCAN-11](tasks/scan-11-fit-mining-batches-to-cargo-space.md). Use the
current resources and equipment for the first pass. New trading systems,
respawning old rewards, live remote wreck inventories, a dedicated push
service and a redesign of the system map are outside this milestone.

## Verification record

Pending. Record the fixtures, seeds, measured results, test commands,
live checks and remaining limitations here as work lands. Distinguish a
seeded day-100 fixture from ordinary play and an interleaved simulation
from real database concurrency.
