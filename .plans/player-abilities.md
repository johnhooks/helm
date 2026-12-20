# Complete player abilities for WordPress and MCP

Work started on `feat/player-abilities`. The [pilot proposal](../docs/ideas/player-abilities.md)
describes the decisions to support. The [ability reference](../docs/dev/abilities.md)
lists what works today.

## Outcome

After a failed scan toward Tau Ceti, a pilot can check retained work,
compare scan intensities, inspect the hold, change power mode or fit a
spare, then order a new attempt. The same pilot can find a destination,
check a known route against the ship's limits and review private findings.
All of this should work through an authenticated MCP client under the
same rules as the Bridge.

Start with ABILITY-01 through 05 for power and scanning. The hold and
loadout work can proceed independently of navigation. The plan adds nine
abilities and extends four. Each change includes its own MCP support.

## Delivery

| Task | Scope | Requires |
| --- | --- | --- |
| [ABILITY-01](tasks/ability-01-expand-ship-system-readings.md) done | Extend `helm/inspect-ship` | None |
| [ABILITY-02](tasks/ability-02-configure-owned-ship-settings.md) done | Add `helm/configure-ship` | 01 |
| [ABILITY-03](tasks/ability-03-preview-route-scan-costs.md) done | Add `helm/preview-route-scan` | None |
| [ABILITY-04](tasks/ability-04-select-route-scan-intensity.md) done | Extend `helm/scan-route` | 03 |
| [ABILITY-05](tasks/ability-05-complete-system-scan-quotes.md) done | Extend `helm/system-discoveries` | None |
| [ABILITY-06](tasks/ability-06-inspect-ship-cargo-hold.md) done | Add `helm/inspect-cargo` | None |
| [ABILITY-07](tasks/ability-07-inspect-loadout-and-spares.md) done | Add `helm/inspect-loadout` | None |
| [ABILITY-08](tasks/ability-08-swap-carried-ship-components.md) done | Add `helm/swap-component` | 06, 07 |
| [ABILITY-09](tasks/ability-09-list-private-navigation-discoveries.md) done | Add `helm/list-known-nodes` and extend `helm/list-known-edges` | None |
| [ABILITY-10](tasks/ability-10-search-visible-star-systems.md) done | Add `helm/search-stars` | None |
| [ABILITY-11](tasks/ability-11-read-private-drive-observations.md) done | Add `helm/list-observations` | None |
| [ABILITY-12](tasks/ability-12-preview-known-jump-routes.md) | Add `helm/preview-jump` | None |
| [ABILITY-13](tasks/ability-13-verify-player-abilities-through-mcp.md) | Compare the Bridge, Abilities REST and authenticated MCP | 02, 04, 05, 08, 09, 10, 11, 12 |

Keep the current one-ship rule. Ship configuration initially accepts only
power mode. A component swap moves inventory and needs a revision check.
Forecasts use the ship as equipped. Hypothetical refits, new operating
settings, autonomous orders and new detection mechanics remain separate.

[The route planner](../src/Helm/Abilities/Player/PlanRoute.php) already
finds a path. [NAV-29](tasks/nav-29-add-player-route-planning-abilities.md)
also proposes shortcut comparisons. The jump task covers feasibility of
an explicit route. Whichever lands first, ABILITY-12 or
[NAV-25](tasks/nav-25-add-jump-route-preview.md), should provide one
shared estimator for both. NAV-25 owns the Bridge draft and REST preview.

## Registration and verification

-   Follow the [existing abilities](../src/Helm/Abilities/Player/InspectShip.php).
    Define input and output schemas, permission and execution callbacks,
    REST and MCP visibility metadata and accurate read-only, destructive
    and idempotent annotations. Add new registration classes to
    [Provider](../src/Helm/Abilities/Provider.php). Extend existing
    contracts without breaking callers.
-   Add each new ability ID to the dedicated server's
    [explicit tool list](../src/Helm/Abilities/McpServer.php).
    For example, `helm/configure-ship` becomes `helm-configure-ship`.
    Existing tools keep their registrations. Keep game logic in the
    same services the Bridge calls.
-   Derive pilot identity from WordPress. Enforce ownership on every
    ship operation through the existing permission checks, including
    for administrators. Scope private records to that pilot. Return safe
    errors and log useful diagnostics without credentials.
-   Extend [registration coverage](../tests/Wpunit/Abilities/ProviderTest.php)
    and focused ability tests. Verify success and denial through WordPress
    and Abilities REST. Check that reads have no gameplay side effects.
    Test the dedicated tool list against the expected names so a missing
    registration fails before manual testing.
-   On the [local MCP server](../docs/dev/abilities.md#local-mcp-server-lando),
    refresh discovery with `tools/list`. Verify the schema and call the
    tool with `tools/call` as the owner and with invalid or forbidden input.
    Check that failures are recognizable as errors and preserve safe
    Helm codes. Record evidence on the task.
-   Move verified behavior and examples into the reference and remove
    the corresponding proposal when each change ships.

## Verification flight

1. Use two local pilots with different discoveries and one ship each.
   Give the first a known multi-leg route, a spare and a route scan
   interrupted by power loss. Record starting charge, work and inventory.
2. Compare readings and forecasts from the same starting state. Confirm
   that a preview leaves the ship idle. Change power mode, compare and
   fit a spare, retry a stale swap, then start the chosen scan once.
   Compare the resulting action, inventory and charge with the Bridge.
3. Check retained System Scan effort, dated observations and remote
   readings. Search a distant star, list known nodes and edges, plan a
   route and estimate its cost. Check drive history separately.
4. Repeat with the other pilot and known foreign IDs. Check hidden
   matches, counts and errors. Confirm that switching accounts does not
   carry over access. Verify anonymous rejection and the local-only
   simulator restriction.
5. Confirm that WordPress abilities still work without the optional
   adapter. With Helm's MCP flag off, check the dedicated route separately
   from the adapter's independent default server.
