# Game abilities

Helm registers gameplay operations, catalog reads and a local simulator through the
WordPress Abilities API. The [available operations](#available-operations) also form
the [local MCP server](#local-mcp-server-lando) tool list. See the
[verification flight](../../.plans/player-abilities.md#verification-flight) for an
example of how to combine these tools.

Player orders affect the running game. They use the same action factory and public
action serializer as the Bridge.

## Where to add gameplay features

The Bridge and MCP are the two ways we want players to interact with Helm. When
expanding the Bridge, check whether a pilot can make the same decision and take the
same action through the WordPress Abilities API. Extend an existing ability when it
already describes that operation. For a new operation, define the ability and review
whether to expose it through MCP. Both paths should enforce the same ownership,
discovery and action rules through shared game services.

Preserve
[WordPress REST linking and embedding](https://developer.wordpress.org/rest-api/using-the-rest-api/linking-and-embedding/)
when sharing a resource with an ability. For example, ship GET and PATCH both return
the same `self` and embeddable `helm:systems` links. WordPress resolves
`_embed=helm:systems` on either response. The configuration ability uses the same
ship state fields without the REST links or embedded systems.

Reserve WP-CLI for setup, administration, queue operations, diagnostics and
simulation. Keep player workflows in the Bridge and the Abilities API.

## Code structure

Abilities are grouped by data scope under `src/Helm/Abilities`:

-   `Player/` covers ships, exploration, route planning and action history.
    `ExploreSystem` registers four related operations.
-   `System/` covers system inspection and product catalog reads.
-   `Simulation/` runs isolated route scan trials for local administrators.
-   `Support/`: shared collection/action schemas and action submission diagnostics.
-   `Provider.php` and `McpServer.php`: registration and optional MCP transport.

Each ability registers its schema and callbacks with WordPress. Call
`wp_get_ability($name)->execute($input)` to run validation and permission checks.
The local simulator declares `manage_options` through WordPress 7.2's
`required_capabilities` and checks its environment separately.

`PlayerPermissions` reads ability inputs. `ShipPermissions` reads REST route
parameters. Both delegate ownership to `ShipAccess` on each request, including for
administrators. `ActionHistory` provides the same public records and cursor to both
callers. REST publishes the cursor in its next link and the ability returns
`next_before`. `SystemExploration` supplies private discoveries and quotes to both
interfaces.

Register new abilities in the provider. Add them to the MCP server's explicit tool
list only when they should be exposed over MCP. Keep game rules in the existing
services.

## Available operations

The [MCP server](../../src/Helm/Abilities/McpServer.php) exposes the
[registered abilities](../../src/Helm/Abilities/Provider.php) with a hyphen in place
of the slash. For example, call `helm-inspect-ship` over MCP for
`helm/inspect-ship`. Brackets mark optional inputs.

### Ships and navigation

Helm supports one ship per pilot. Use `helm/list-ships` to look up your ship ID. The
response contains an empty `ships` list if you have no ship.

| Ability                   | Inputs                                                      | Result                                                                           |
| ------------------------- | ----------------------------------------------------------- | -------------------------------------------------------------------------------- |
| `helm/list-ships`         | [`page`, `per_page`]                                        | The pilot’s ship ID and name in the `ships` list                                 |
| `helm/inspect-ship`       | `ship_id`                                                   | State, position, equipment, power, shields, recovery rates, core life and ranges |
| `helm/inspect-cargo`      | `ship_id` [`page`, `per_page`]                              | Loose inventory items and whole-hold totals                                      |
| `helm/inspect-loadout`    | `ship_id`                                                   | Fitted items, compatible spares, revision and projected changes                  |
| `helm/swap-component`     | `ship_id`, `slot`, `inventory_id`, `revision`               | Updated loadout after a single refit                                             |
| `helm/configure-ship`     | `ship_id`, `power_mode`                                     | Updated operational ship state                                                   |
| `helm/search-stars`       | `query` [`limit`]                                           | Visible star names, catalog IDs and destination node IDs                         |
| `helm/list-scan-targets`  | `ship_id` [`page`, `per_page`, `radius_ly`]                 | Nearby systems, positions and discovery flags                                    |
| `helm/list-known-nodes`   | [`page`, `per_page`]                                        | Private waypoints and hidden systems, even without a known edge                  |
| `helm/list-known-edges`   | [`page`, `per_page`]                                        | The pilot's discovered connections, distances and discovery times                |
| `helm/plan-route`         | `ship_id`, `target_node_id`                                 | Shortest known path by distance, ordered legs and edge IDs for a jump            |
| `helm/preview-route-scan` | `ship_id`, `target_node_id` [`source_node_id`, `intensity`] | Retained work, hourly work and a conditional power and discovery forecast        |
| `helm/scan-route`         | `ship_id`, `target_node_id` [`source_node_id`, `intensity`] | Queued route scan                                                                |
| `helm/preview-jump`       | `ship_id`, `from_node_id`, `target_node_id`, `route`        | Directed legs, costs and first resource shortfall                                |
| `helm/jump`               | `ship_id`, `from_node_id`, `target_node_id`, `route`        | Queued jump along ordered discovered edges                                       |

`helm/inspect-ship` reports current `power` in MJ and `shields` in shield units at
the same instant. `recharge_per_hour` and `shield_regen_per_hour` are the
corresponding hourly recovery rates. `output_multiplier` includes the current power
mode and fitted core. The two ranges are in light-years. Use
`state.current_action_id` to look up an active order. Position is the last reached
node and `equipment` identifies products by slot.

`helm/configure-ship` accepts `efficiency`, `normal` or `overdrive` as `power_mode`.
It preserves stored charge. Selecting the current mode leaves the ship unchanged. If
a checkpoint is overdue, wait for the pending action update before changing modes.
The response matches the Bridge ship endpoint. Inspect the ship again for effective
rates.

Use `helm/preview-route-scan` with the current ship and a visible target. The
optional source must match the ship's location. Choose `economy`, `normal` (default)
or `fast`. The forecast starts with `retained_work` and `work_per_hour`. Each point
gives elapsed hours, charge in MJ, draw in MJ/hour and cumulative probability of the
next discovery from 0 to 1. A null `stop_after_seconds` means no estimated depletion
in 12 hours. A waypoint changes the next leg. Preview again after a discovery.

`helm/scan-route` accepts the same inputs as the preview. Omit intensity for normal
operation. Submission always checks the latest ship and target. After a power
failure, a retry from the same origin toward the same target keeps work on the
current leg. A manual stop clears that work.

Use `helm/inspect-cargo` for individual items, newest IDs first. Each item's
`volume` covers the entire stack. `capacity`, `used` and `free` measure the whole
hold in cubic metres on every page. Components with a rated life report `condition`
as a fraction. Fitted items are excluded.

Use `helm/inspect-loadout` even while an action runs. Each spare lists a compatible
slot and a `delta` for replacing that one component at the current power mode. Add
these changes to `readings`. Accuracy and navigation changes are percentage points.
Capacity and footprint are in cubic metres. Two spares with the same product ID can
have different condition and inventory IDs. Comparing them leaves the ship
unchanged.

For `helm/swap-component`, use a spare's slot and inventory ID with the revision
from the same inspection. Only an idle ship can swap. The displaced item returns to
cargo. If the revision changed or the response was lost, inspect again before
choosing another swap.

Use `helm/list-known-nodes` for privately discovered locations. Public catalog stars
do not require discovery. Join `node_id` with the two endpoint IDs in
`helm/list-known-edges`. Both lists report the signed-in pilot's `discovered_at` in
UTC.

Search with a name or catalog ID, for example `Tau Ceti` or `HIP_8102`.
`helm/search-stars` returns up to 20 matches by default (maximum 50). If `has_more`
is true, narrow the query. Several stars can share a node. Use its `node_id` to plan
a route or preview a scan.

Pass the ordered edge IDs from `helm/plan-route` as `route` to `helm/preview-jump`.
It estimates an immediate departure. Each leg charges power on departure and allows
recharge during travel. The ship loses `core_wear` on arrival, rounding `core_cost`
up **per leg**. `first_infeasible_leg` counts from one and is null when resources
suffice. Totals always cover the whole plan. The preview reserves nothing. Submit
the same input to `helm/jump` when the ship is idle.

### Exploration and resources

| Ability                   | Inputs                                             | Result                                                                      |
| ------------------------- | -------------------------------------------------- | --------------------------------------------------------------------------- |
| `helm/system-discoveries` | `ship_id` [`node_id`]                              | Private observations, survey progress and operation quotes                  |
| `helm/survey-system`      | `ship_id`, `node_id` [`focus`]                     | Queue System Survey (default) or System Scan (`focus: "system"`)            |
| `helm/mine-deposit`       | `ship_id`, `node_id`, `discovery_key` [`quantity`] | Repeated mining cycles with a limit of 1 to 10 units per cycle (default 10) |
| `helm/salvage-wreck`      | `ship_id`, `node_id`, `discovery_key`              | Repeated salvage cycles recovering one component at a time                  |

Call `system-discoveries` with your ship ID. Omit `node_id` for your current system
or pass the original system's ID after departure. Mining and salvage require your
ship to be in the target system.

For System Scan, the quote and action result report `sustained`. When true, recharge
covers the scan while the ship stays in Efficiency mode. The quoted resource and
salvage rates include any reduction in output. For a finite scan,
`endurance_seconds` estimates the time to battery depletion from the quoted
checkpoint at the current settings. System Scan action findings include
`elapsed_seconds` from the start of that attempt.

Local and remote reads return the same private observations. For deposits,
`details.initial_units` is the starting size and `details.remaining_units` is the
amount first observed. Use `details.last_observed_units` after mining, falling back
to `details.remaining_units` when absent. Zero confirms exhaustion. Treat missing
readings as unknown. The former `current_units` field is removed. `last_observed_at`
starts at `discovered_at`. Both timestamps are UTC. Only the pilot's own mining and
salvage observations advance the timestamp. A failed read returns
`helm.system.exploration_read_failed`. An exhausted deposit or an unavailable wreck
is rejected before the first charge. A competing pilot can still take the last ore
or module during a paid cycle.

Wreck details describe the recorded module. Salvage updates the recovering pilot's
wreck status at the checkpoint. A rejected order leaves the saved reading unchanged.
The original scan result and `discovered_at` stay fixed at the discovery checkpoint,
even if the worker ran late.

At the ship's current node, `focus: "survey"` charts planets and belts and finishes
automatically. Once `survey_complete` is true the pilot cannot start another
structural survey there. `focus: "system"` remains available and runs until
cancellation or power depletion. Its one charge advances `resource_work` and
`salvage_work` at `resource_rate` and `salvage_rate`. Each five-minute checkpoint
can report a deposit, a wreck, both or neither. A survey is optional. The `scans`
object quotes both operations under `survey` and `system`.

At the current node each quote includes `retained_work`, `initial_power`,
`maximum_power` and `recharge_per_hour`. The System Scan quote also reports saved
`resource_work` and `salvage_work`. These values measure search effort and do not
predict the next find. `sustained` indicates that the core can regulate the draw.
When present, `endurance_seconds` estimates time to depletion. Remote rates are
informational. A pilot must be at the node to start an operation.

### Action history and controls

| Ability              | Inputs                           | Result                                                            |
| -------------------- | -------------------------------- | ----------------------------------------------------------------- |
| `helm/list-actions`  | `ship_id` [`per_page`, `before`] | Retained actions, newest first, with `has_more` and `next_before` |
| `helm/get-action`    | `action_id`                      | Status, progress and next checkpoint                              |
| `helm/cancel-action` | `action_id`                      | Stops a route scan, system scan, mining or salvage operation      |

### Catalog and simulation

| Ability               | Inputs                                                                                             | Result                                                                        |
| --------------------- | -------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------- |
| `helm/inspect-system` | `node_id`                                                                                          | Published stars at a visible system, coordinates and confirmed planet counts  |
| `helm/list-products`  | [`type`, `page`, `per_page`]                                                                       | Component blueprints, including all versions                                  |
| `helm/get-product`    | `product_id`                                                                                       | Exact blueprint version and raw component stats                               |
| `helm/simulate-scan`  | `distance_ly` plus optional [trial settings](../../src/Helm/Abilities/Simulation/SimulateScan.php) | Repeatable trials with isolated ships, available only to local administrators |

### Using the results

Use `plan-route` for a path from the current ship position. A reachable path
establishes connectivity. Power, core life and ship availability still affect
whether the ship can complete the jump.

Numbered pages default to 20 items and are limited to 100. Collection results
include `total`, `page`, and `has_more`. Read all known-edge pages if building your
own graph. Edges are traversable in either direction; their order must form a
continuous path from the ship's current node to the target. The server validates
ownership, discovery, route continuity, and normal gameplay constraints on
submission.

Scan submission accepts one origin field, `source_node_id`. If supplied, it must
match the ship's current position; a mismatch is rejected rather than replaced. If
omitted, the server captures the position. Scan params do not add a separate
`from_node_id`. Jumps and discovered-connection records retain `from_node_id`. Scan
distance is calculated by the backend at launch and returned as
`result.distance_ly`, not accepted as a scan param. Public paths, discovered-ID
arrays, and discovery source/target fields are projections of the stored discovery
facts; progress is projected from runtime state. None of those derived views is
persisted as a second copy.

Ship and action access requires ownership, including for administrators. No ability
accepts a caller-supplied owner. Scan targets expose star names and distances, and
`has_discovered_route`: whether this player has discovered a direct edge from the
current node to that target. The flag does not mean indirectly reachable or
previously scanned. It is fetched in one query limited to the current page of target
IDs; empty pages skip that lookup. Global route discovery information is not
exposed. `has_any_discovered_route` indicates whether any edge this player has
discovered touches the target. It includes disconnected graph components and does
not guarantee a path from the ship. It uses one additional query restricted to the
current page of target IDs, skipped for empty pages. Both repository lookups reject
more than 100 input IDs with an `InvalidArgumentException` before querying.
Duplicates count toward the limit; the scan-target page schema uses that same
repository limit. Action output excludes private runtime history, random rolls, and
future outcomes.

System abilities require a logged-in player but no ship ownership. System inspection
accepts the node IDs returned by ship inspection or scan targets; it reads published
catalog stars, not route discoveries or generated planets. Missing physical values
are `null`, and distances are measured from Sol.

Products describe blueprints, not inventory, stock, prices, or effective ship
performance. Catalog types are `core`, `drive`, `sensor`, `shield`, and `nav`.
`list-products` sorts by ID and includes old versions. It currently reads the
matching catalog through the existing repository, then paginates in memory; it does
not introduce a repository pagination method. `get-product` describes the
type-dependent meanings of the raw stat columns in its tool description. For
sensors, `rate` is base route scan draw in MJ/hour before intensity and power-mode
scaling; `range` is a performance reference, not a targeting cutoff.

From the plugin directory inside the WordPress environment:

```bash
wp --user=admin eval-file bin/run-ability.php helm/inspect-system '{"node_id":21}'
wp --user=admin eval-file bin/run-ability.php helm/list-products '{"type":"sensor"}'
wp --user=admin eval-file bin/run-ability.php helm/get-product '{"product_id":1}'
```

Use IDs from your installation. Tests mirror `Player/` and `System/`, with one class
per ability. Each test class composes its own fixtures with existing Helm helpers;
there is no shared, fixed ability scenario.

## Exploration context

The star catalog is public. Discoveries belong to the pilot and persist across
sessions. Knowing another pilot’s waypoint ID grants no access. Inspection, scan
previews, route planning and action submission handle an undiscovered ID like a
missing ID. [Node and edge reads](star-catalog.md#browser-storage-and-recovery)
enforce the same boundary.

A successful route checkpoint grants the connection and both hidden endpoints
together. If the next sweep runs out of power, or the pilot stops scanning, those
grants survive. Repeating a discovery keeps its first timestamp. For an isolated
known waypoint, `plan-route` can return `reachable: false` and an empty route. A
jump needs a continuous path of edges discovered by this pilot.

`inspect-ship`, `inspect-system`, and each `list-scan-targets` entry include
`position: {x, y, z}` from the navigation graph. Ship position is its last reached
node (`state.node_id`) throughout a jump. Missing ship state or an absent navigation
node returns a 422 error. Reading a ship never initializes it or moves it to Sol.
Inspect `current_action_id` with `get-action` to see the next destination and
scheduled checkpoint.

Use coordinate vectors to compare headings and choose targets that extend a route.
Navigation coordinates use the same scale as route edge distances. System stars'
`distance_from_sol_ly` is separate catalog metadata; use the graph coordinates for
route geometry rather than deriving headings from radial catalog values.

`inspect-ship.equipment` maps `core`, `drive`, `sensor`, `nav`, and `shield` to
product IDs. Read those blueprints with `get-product` when assessing a ship's
capabilities. Raw blueprint stats are not effective ship performance.

`list-scan-targets.radius_ly` accepts 0.001 through 100. When omitted, the listing
uses the sensor reference range. This is a target-search radius, not a scan
eligibility boundary; callers can widen it to explore beyond that reference.
Ownership-scoped discovery flags and pagination remain unchanged.

`list-actions` reads retained activity for an owned ship, including current and
finished actions, using the existing public serializer. It returns `actions`,
`has_more`, and `next_before`; pass `next_before` as `before` for the next page.
Pages default to 20, with a maximum of 100. There is no total-count query. Use
fulfilled jump actions to reconstruct completed travel; failed or partial jumps may
still contain reached legs in their public results, while pending jumps describe
intent. This is retained action history, not a permanent visit ledger: pruning or
development resets can remove records. Reading history does not process actions,
charge power, or expose runtime state.

## Action cancellation

`helm/cancel-action` accepts `{"action_id": 123}`. The MCP Adapter exposes it as
`helm-cancel-action`. It shares the `ActionCancellation` service with
`POST /helm/v1/actions/{actionId}/cancel`; both enforce ship ownership.

Route and system scans can be stopped. Stopping preserves discoveries, completed
cycles, and power already spent, but does not run the pending cycle. For route
scans, the result reports `progress.stop_reason: "player_stopped"`; the action
becomes `partial` with discoveries or `fulfilled` without them. The next checkpoint
is cleared and the ship is available immediately. A subsequent scan retains known
connections but starts with zero accumulated route work.

System scans report top-level `stop_reason: "player_stopped"` and become `partial`.
Their accumulated work persists per player, system and focus. Restarting retains
depth and draw. The system scan timeline card has a working **Stop scanning**
control.

Stopping mining or salvage keeps cargo from completed cycles. The unfinished cycle
stays paid and yields no more cargo. The action becomes `partial` with
`stop_reason: "player_stopped"`.

The service locks the action row and reads fresh state before changing it. If a
queue worker already holds a processing claim, cancellation returns
`helm.action.in_progress` (HTTP 409). Inspect the action and retry after that
update; this error does not mean the scan stopped. Otherwise cancellation wins over
unclaimed overdue work. Repeated cancellation returns finished actions unchanged and
emits no duplicate updates.

Jump cancellation returns `helm.action.cancellation_unsupported`; stopping at the
next waypoint is a separate follow-up. The timeline's **Stop scan** button uses the
shared cancellation endpoint and displays the returned action. Refresh MCP tool
discovery after deploying the ability.

## Local harness

The harness invokes the registered ability's `execute()` method, including its
schema validation and permission callback. Select the player with WP-CLI's `--user`;
an invocation without a logged-in player is rejected.

From a WordPress environment, with the working directory set to the Helm plugin:

```bash
wp --user=admin eval-file bin/run-ability.php helm/list-ships '{}'
wp --user=admin eval-file bin/run-ability.php helm/inspect-ship '{"ship_id":42}'
wp --user=admin eval-file bin/run-ability.php helm/list-scan-targets '{"ship_id":42}'
wp --user=admin eval-file bin/run-ability.php helm/list-known-edges '{}'
wp --user=admin eval-file bin/run-ability.php helm/search-stars '{"query":"Tau Ceti"}'
wp --user=admin eval-file bin/run-ability.php helm/inspect-loadout '{"ship_id":42}'
wp --user=admin eval-file bin/run-ability.php helm/preview-route-scan \
  '{"ship_id":42,"target_node_id":9,"intensity":"fast"}'
wp --user=admin eval-file bin/run-ability.php helm/preview-jump \
  '{"ship_id":42,"from_node_id":1,"target_node_id":9,"route":[12,15]}'
```

For this repository's running Lando app:

```bash
docker exec --user www-data \
  --workdir /app/wp-content/plugins/helm helm_appserver_1 \
  wp --user=admin eval-file bin/run-ability.php helm/list-ships '{}'
```

Use the IDs returned for your own ship and discoveries. These examples change game
state.

```bash
wp --user=admin eval-file bin/run-ability.php helm/configure-ship \
  '{"ship_id":42,"power_mode":"efficiency"}'
wp --user=admin eval-file bin/run-ability.php helm/scan-route \
  '{"ship_id":42,"target_node_id":9}'
wp --user=admin eval-file bin/run-ability.php helm/get-action '{"action_id":123}'
wp --user=admin eval-file bin/run-ability.php helm/jump \
  '{"ship_id":42,"from_node_id":1,"target_node_id":9,"route":[12,15]}'
```

Submission returns immediately. `deferred_until` is the next checkpoint, not a
promise that the entire route or scan will finish then. Reads do not process queued
actions. The worker runs `wp helm action run`. For diagnostics,
`wp helm action process` can process actions that are already due. It does not
advance time.

Submissions are not idempotent. After an ambiguous transport failure, inspect the
ship's `state.current_action_id` and read that action before retrying. Use the
action's `real_seconds_until_checkpoint` to schedule the next check. A zero means
the checkpoint is due and the worker may still be processing it. A null means there
is no upcoming checkpoint. Read the action again after a rate change.

`helm/inspect-ship`, the REST ship response and public action projections carry a
`clock` sample with UTC `server_time`, UTC `game_time` and integer `speed`.
Deadlines, recharge and durations use game time. A five-minute scan cycle takes
about five real seconds at 60×, plus worker and delivery latency. A replayed event
carries its original sample. Use a fresh read for current estimates.

## Remote AI clients

For a player's first connection, see
[Connect an MCP client](../user/connect-a-client.md) and
[Build an autopilot](../user/autopilot.md). The client schedules its own checks. The
Origin continues to process accepted orders independently.

Abilities opt into the core authenticated REST surface with `meta.show_in_rest`.
Read operations use GET; submissions use POST. For example:

```text
GET /wp-json/wp-abilities/v1/abilities/helm/inspect-ship/run?input[ship_id]=42
POST /wp-json/wp-abilities/v1/abilities/helm/scan-route/run
{"input":{"ship_id":42,"target_node_id":9}}
```

Use WordPress REST authentication, such as an application password for the player's
account over HTTPS. The transport authenticates the user; ability permissions still
enforce ownership.

## Local MCP server (Lando)

For multi-pilot testing, use the
[Helm playtest skill](../../.agents/skills/helm-playtest/SKILL.md). Each pilot has a
separate subscriber account, ship and connection file.

```bash
lando rebuild -y         # once after pulling the port/tooling changes
lando mcp-setup admin    # optional argument: WordPress player login
```

`lando mcp-setup` runs `bin/setup-mcp-adapter.sh`. Setup installs the pinned
official WordPress MCP Adapter **0.7.0**, activates it, enables `HELM_MCP_ENABLED`,
and disables debug display (logging stays enabled) so PHP notices do not corrupt
protocol responses. It requires `WP_ENVIRONMENT_TYPE=local`. Repeated setup retains
a saved, unrevoked application password for that player.

The dedicated server ID is `helm`. Its
[tool list](../../src/Helm/Abilities/McpServer.php) includes both ship operations
and catalog reads. MCP names replace the ability slash with a hyphen, e.g.
`helm-inspect-ship`. The endpoint is:

```text
https://helm.lndo.site:6010/?rest_route=/helm-mcp/v1/server
```

The query route works even when WordPress pretty permalinks are disabled. Lando
publishes HTTPS on **127.0.0.1:6010**. This is a local development setup; the route
is also reachable through Lando's normal site URL. The dedicated server registers
only when the local environment and enable flag both match. The adapter also
provides its own default server; this switch does not disable that plugin's
independent routes.

Credentials are stored in gitignored `tmp/mcp/connection.json` with mode 0600,
inside a mode 0700 directory. They authenticate as the selected player, so ship
ownership checks still apply, including to administrators. Application passwords
carry that account's WordPress permissions; they are not scoped exclusively to Helm.
Prefer a player account for agent experiments. Revoke the named
`Helm local MCP harness` password in the user's WordPress profile when finished;
rerunning setup then generates a replacement. Switching players creates another
password; revoke the previous player's password separately if no longer needed.

For an MCP-capable agent client, configure an HTTP MCP connection with the saved
`url` and an `Authorization` header containing the saved `authorization` value.
Trust the Lando CA (`~/.lando/certs/LandoCA.crt`) in that client's runtime. Keep
credentials in local client configuration, never tracked project files. Helm
execution failures preserve `isError: true` and include JSON diagnostic text
containing error codes, messages, and error data. Action rejection data includes the
ship, action type, parameters, and next-step guidance. The adapter's earlier
permission failures remain ordinary MCP error text; HTTP authentication failures
retain their HTTP response body. No stack traces or private scan outcomes are
returned. The same tools can support a future model-driven autopilot; this setup
does not add an autonomous decision loop.

To stop the dedicated server, set `HELM_MCP_ENABLED` to false in local wp-config.
Deactivate `mcp-adapter` to stop all adapter servers. Remove the Lando port mapping
and rebuild if the dedicated port is no longer wanted. The direct WP-CLI harness and
Abilities REST routes work independently of the MCP plugin.

See the
[Abilities API PHP reference](https://developer.wordpress.org/apis/abilities-api/php-reference/)
and [MCP Adapter](https://github.com/WordPress/mcp-adapter).

## Verification

```bash
bin/test-wpunit Abilities
composer analyse
composer lint
```

Integration tests exercise registered abilities on WordPress with real database
fixtures: player isolation, input rejection, discovery boundaries, asynchronous
action submission, private-state omission, and execution over the abilities REST
endpoint. Tests use the test database, not the running app's ships.
