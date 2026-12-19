# Let pilots make informed decisions through MCP

The [player abilities milestone](../../.plans/player-abilities.md) tracks
these proposals. The [Abilities API reference](../dev/abilities.md#available-operations)
lists the tools pilots can use today. The [AI crew proposal](wp-abilities-api.md)
explores a separate question of how much authority a pilot might delegate.

## A flight to test

> My last scan toward Tau Ceti stopped when I ran out of power. How much
> work did I keep? Would another power mode or a spare navigation computer
> give me a better chance on the next attempt?

A pilot can already inspect the ship, read the last action and order
another scan. The missing step is comparing options before spending power
or changing equipment. Start there. A useful MCP client should be able to
explain its recommendation using the same information a pilot sees on
the Bridge.

## Start with power and scans

| Proposal | Decision it supports |
| --- | --- |
| Extend `helm/inspect-ship` | How quickly will power recover? What are my current shield strength and effective system rates? |
| Add `helm/preview-route-scan` | Given this ship, target and retained work, how do power and discovery chance change over time? When might the ship run out of power? |
| Extend `helm/scan-route` | Choose the same economy, normal or fast intensity used in the forecast. Keep normal as the default. |
| Add `helm/configure-ship` | Change operating settings under the same restrictions as the Bridge, starting with power mode. |

Use the existing route scan forecast for the current ship. Keep the
local administrator's `helm/simulate-scan` for isolated experiments.
Decide whether to support hypothetical modes and equipment in previews
before promising comparisons. A preview should never change a setting,
start an action or disclose a future roll.

### Configure an owned ship

Pair `helm/inspect-ship` with `helm/configure-ship`. Accept `ship_id` and
only the settings the pilot wants to change. Initially support just
`power_mode` with `efficiency`, `normal` or `overdrive`. Add each future
setting to the ability schema once its gameplay rules are defined.

Share a ShipLink service with the [Bridge's ship endpoint](../../src/Helm/Rest/ShipController.php).
Reject empty updates, unknown settings and invalid values. Apply all
requested settings in one transaction and leave omitted settings alone.
Preserve stored charge and the existing checkpoint rules when switching
power modes. Return the updated ship. Keep component swaps separate
because they move inventory.

## Make the hold and loadout useful

| Proposal | Decision it supports |
| --- | --- |
| Add `helm/inspect-cargo` | What am I carrying, in what condition, and how much room remains for another mining or salvage cycle? |
| Add `helm/inspect-loadout` | Which components fit each slot? Which spares are aboard, and what would change if I installed one? |
| Add `helm/swap-component` | Fit a compatible spare from this idle ship's hold and return the displaced component to cargo. |

Product IDs identify blueprints. A swap needs the specific inventory item,
slot and loadout revision. Preserve the Bridge's ownership and stale
revision checks. If a comparison goes stale, show the current loadout
before the pilot chooses again.

## Make discoveries easier to use

| Proposal | Decision it supports |
| --- | --- |
| Add `helm/list-known-nodes` | Which waypoints and hidden systems have I discovered, including those with no known edge? |
| Extend `helm/list-known-edges` | When did I discover each connection between the listed endpoints? |
| Add `helm/search-stars` | Where is a visible star by name or catalog ID, even outside the nearby list? |
| Add `helm/list-observations` | What drive activity did this ship observe, where and when? |
| Add `helm/preview-jump` | Can this ship fly the proposed legs? Estimate elapsed time, power and core wear. |
| Extend `helm/system-discoveries` | How much search effort did I keep, and can I sustain the next scan? |

Keep connectivity separate from feasibility. A pilot may know a path
that the ship cannot finish. Preview the exact edge list the pilot would
submit to `helm/jump`. For system scans, add retained effort to the
existing rate and endurance estimates. Keep future discoveries hidden.

## How to evaluate an addition

Try the same decision in the Bridge and over MCP with the same pilot.
Check that both see the same costs, private discoveries and restrictions.
Repeat with another pilot who lacks the discovery. Search results and
previews must respect that difference even if the caller knows the ID.

When a proposal ships, move its verified inputs and behavior into the
[reference](../dev/abilities.md#available-operations) and remove the
proposal here. [Autopilot playtesting](autopilot-playtesting.md) can help
identify which decisions still require guessing.
