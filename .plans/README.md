# Project Board

This is the repo-native tracking document for current Helm implementation tasks.
Completed tasks are archived in `.plans/tasks/.archive/`.

The [error handling milestone](error-handling.md) groups the remaining review
findings into five tasks and records four regression checks.

[Ship action diagnostics](ship-action-diagnostics.md) is complete locally.

The [game clock milestone](game-clock.md) is complete locally. See the
[playtest guide](../docs/getting-started.md#accelerated-local-playtests).

Completed locally:
[Complete player abilities for WordPress and MCP](player-abilities.md).

The [original discovery prototype](system-discoveries.md) is retained for historical
reference.

Completed locally: [Continuous system discovery](continuous-system-discovery.md),
including the
[balance trials](../tests/_data/scenarios/system-scan-playtests/balance.md) and
[multiplayer flight](continuous-system-discovery.md#day-100-flight).

Core implemented locally:
[Add optional WebSocket broadcasting](websocket-broadcasting.md).

Implemented locally:
[Run ship actions directly from the game queue](ship-action-queue.md).

Work has started on the [star catalog milestone](star-catalog.md).

Implemented locally:
[Share Datacore across tabs with native IndexedDB](datacore-indexeddb.md).

Work has started on [Public star pages and ship logs](public-star-pages.md).

Implemented locally: [Private waypoint discoveries](private-node-discoveries.md).

## Active

-   [shiplog-02-identify-newly-charted-passages](tasks/shiplog-02-identify-newly-charted-passages.md) -
    Identify newly charted passages. `navigation` `p1`
-   [shiplog-03-select-one-story-per-visit](tasks/shiplog-03-select-one-story-per-visit.md) -
    Select one story per visit. `simulation` `p1`
-   [shiplog-05-publish-delayed-departure-comments](tasks/shiplog-05-publish-delayed-departure-comments.md) -
    Publish delayed departure comments. `dev` `p1`
-   [nav-46-verify-star-catalog-loading-and-recovery](tasks/nav-46-verify-star-catalog-loading-and-recovery.md) -
    Verify star catalog loading and recovery. `testing` `p2`
-   [nav-39-investigate-progressive-star-map-loading](tasks/nav-39-investigate-progressive-star-map-loading.md) -
    Investigate progressive star map loading. `navigation` `p2`
-   [nav-36-rebuild-the-3d-starmap](tasks/nav-36-rebuild-the-3d-starmap.md) -
    Rebuild the 3D starmap. `navigation` `p1`
-   [nav-31-add-accumulated-route-scan-work](tasks/nav-31-add-accumulated-route-scan-work.md) -
    Add accumulated work to route scans. `navigation` `p2`
-   [nav-32-add-star-glyph-route-progress](tasks/nav-32-add-star-glyph-route-progress.md) -
    Add horizontal route and vertical itinerary components. `navigation` `p2`

## Blocked

-   [test-02-research-stub-candidates](tasks/test-02-research-stub-candidates.md) -
    Research stub mocking for NavigationService and ActionProcessor tests. `testing`
    `p3` Blocked by: test-01 should land first so this research can evaluate the
    established stub pattern.

## Ready

-   [actions-06-store-private-action-state](tasks/actions-06-store-private-action-state.md) -
    Store private runtime state on actions. `dev` `p1`
-   [broadcast-04-handle-stale-event-cursors](tasks/broadcast-04-handle-stale-event-cursors.md) -
    Handle stale broadcast cursors. `dev` `p1`
-   [nav-21-add-multiphase-route-scan](tasks/nav-21-add-multiphase-route-scan.md) -
    Add multiphase route scan. `navigation` `p2`
-   [rest-01-add-response-schemas](tasks/rest-01-add-response-schemas.md) - Add
    response schemas to REST controllers. `rest` `p2`
-   [test-01-refactor-scan-resolver-test](tasks/test-01-refactor-scan-resolver-test.md) -
    Refactor scan resolver test to stub navigation service. `testing` `p2`

## Draft

-   [errors-06-align-server-error-codes](tasks/errors-06-align-server-error-codes.md) -
    Keep server error codes in sync. `dev` `p2`
-   [mcp-01-distinguish-live-scans-from-simulation](tasks/mcp-01-distinguish-live-scans-from-simulation.md) -
    Distinguish live system scans from surveys and simulations. `exploration` `p1`
-   [mcp-02-carry-planned-edges-into-jumps](tasks/mcp-02-carry-planned-edges-into-jumps.md) -
    Explain how to pass a planned route into a jump. `navigation` `p1`
-   [mcp-03-surface-required-tool-inputs](tasks/mcp-03-surface-required-tool-inputs.md) -
    Show required inputs before pilots call tools. `testing` `p1`
-   [mcp-04-verify-orders-before-reporting-success](tasks/mcp-04-verify-orders-before-reporting-success.md) -
    Verify accepted orders in pilot reports. `testing` `p2`
-   [mcp-05-explain-busy-ships-and-cancellation](tasks/mcp-05-explain-busy-ships-and-cancellation.md) -
    Explain how to stop scanning before recovery. `exploration` `p2`
-   [mcp-06-explain-route-scan-progress](tasks/mcp-06-explain-route-scan-progress.md) -
    Explain changing route scan odds through MCP. `navigation` `p2`
-   [mcp-07-compare-sensors-for-wreck-searches](tasks/mcp-07-compare-sensors-for-wreck-searches.md) -
    Help pilots compare sensors for wreck searches. `exploration` `p2`
-   [station-01-design-npc-station-cargo-storage](tasks/station-01-design-npc-station-cargo-storage.md) -
    Design cargo storage at NPC stations. `economy` `p1`
-   [ship-03-create-ship-on-user-registration](tasks/ship-03-create-ship-on-user-registration.md) -
    Create a ship when a user registers. `dev` `p2`
-   [scan-27-prototype-receiver-side-ship-scans](tasks/scan-27-prototype-receiver-side-ship-scans.md) -
    Prototype receiver-side ship scans. `dsp` `p2`
-   [nav-56-share-star-selection-across-maps](tasks/nav-56-share-star-selection-across-maps.md) -
    Share star selection across maps. `navigation` `p2`
-   [shiplog-09-explore-longer-system-histories](tasks/shiplog-09-explore-longer-system-histories.md) -
    Explore longer system histories. `simulation` `p3`
-   [shiplog-06-check-public-logs-against-detection](tasks/shiplog-06-check-public-logs-against-detection.md) -
    Check public logs against passive detection. `testing` `p1`
-   [shiplog-07-compare-optional-model-narration](tasks/shiplog-07-compare-optional-model-narration.md) -
    Compare optional model narration. `simulation` `p3`
-   [nav-57-catalog-without-persistent-object-cache](tasks/nav-57-catalog-without-persistent-object-cache.md) -
    Evaluate catalog loading without a persistent object cache. `navigation` `p3`
-   [scan-22-playtest-active-ship-detection](tasks/scan-22-playtest-active-ship-detection.md) -
    Playtest active ship detection and passive warning. `dsp` `p2`
-   [scan-26-recheck-known-system-discoveries](tasks/scan-26-recheck-known-system-discoveries.md) -
    Recheck known sites with a local sensor command. `exploration` `p2`
-   [scan-25-evaluate-paging-private-system-records](tasks/scan-25-evaluate-paging-private-system-records.md) -
    Evaluate paging private system records. `exploration` `p2`
-   [scan-09-include-confirmed-planets-in-surveys](tasks/scan-09-include-confirmed-planets-in-surveys.md) -
    Include confirmed catalog planets in system surveys. `exploration` `p2`
-   [scan-11-fit-mining-batches-to-cargo-space](tasks/scan-11-fit-mining-batches-to-cargo-space.md) -
    Fit mining batches to available cargo space. `exploration` `p2`
-   [ui-06-reveal-scan-drafts-in-sidebar](tasks/ui-06-reveal-scan-drafts-in-sidebar.md) -
    Make scan drafts easy to review from the map. `ui` `p2`
-   [sim-01-save-and-resume-simulation-worlds](tasks/sim-01-save-and-resume-simulation-worlds.md) -
    Save and resume worlds for long-running simulation playtests. `simulation` `p2`
-   [broadcast-12-publish-consistent-ship-state-snapshots](tasks/broadcast-12-publish-consistent-ship-state-snapshots.md) -
    Publish ship snapshots from consistent authoritative state. `dev` `p1`
-   [broadcast-10-order-rest-and-live-snapshots](tasks/broadcast-10-order-rest-and-live-snapshots.md) -
    Add record versions for REST and live snapshot ordering. `dev` `p2`
-   [broadcast-13-version-and-publish-fitted-systems](tasks/broadcast-13-version-and-publish-fitted-systems.md) -
    Keep ship state and fitted systems in sync. `dev` `p2`
-   [broadcast-11-define-server-enforced-access-revocation](tasks/broadcast-11-define-server-enforced-access-revocation.md) -
    Define server enforced live access revocation. `dev` `p2`
-   [ship-02-add-ship-configuration-comparison](tasks/ship-02-add-ship-configuration-comparison.md) -
    Add ship configuration comparison to the simulator. `simulation` `p3`
-   [actions-02-add-typed-action-contracts](tasks/actions-02-add-typed-action-contracts.md) -
    Add typed action contracts. `dev` `p2`
-   [actions-07-add-shared-opentelemetry-action-traces](tasks/actions-07-add-shared-opentelemetry-action-traces.md) -
    Add shared OpenTelemetry traces for ship actions. `dev` `p2`
-   [dev-02-convert-js-tooling-to-pnpm](tasks/dev-02-convert-js-tooling-to-pnpm.md) -
    Convert JavaScript tooling to pnpm. `dev` `p1`
-   [dev-04-inject-wordpress-database-connection](tasks/dev-04-inject-wordpress-database-connection.md) -
    Inject the WordPress database connection. `dev` `p2`
-   [dev-05-review-ship-status-command](tasks/dev-05-review-ship-status-command.md) -
    Review the ship status command. `dev` `p2`
-   [dev-06-investigate-graph-export-visibility](tasks/dev-06-investigate-graph-export-visibility.md) -
    Investigate node visibility in graph exports. `simulation` `p2`
-   [dev-07-review-action-list-output](tasks/dev-07-review-action-list-output.md) -
    Review the action list command. `dev` `p3`
-   [dev-08-review-ship-diagnostic-output](tasks/dev-08-review-ship-diagnostic-output.md) -
    Review the ship diagnostic readout. `dev` `p3`
-   [errors-01-review-helm-error-api](tasks/errors-01-review-helm-error-api.md) -
    Review HelmError display API. `dev` `p3`
-   [ui-08-investigate-ship-systems-loadout-assert](tasks/ui-08-investigate-ship-systems-loadout-assert.md) -
    Investigate ship systems loadout assert. `ui` `p2`
-   [nav-13-add-scan-result-reconciler](tasks/nav-13-add-scan-result-reconciler.md) -
    Add a scan result reconciler. `navigation` `p2`
-   [nav-16-show-active-scan-line](tasks/nav-16-show-active-scan-line.md) - Show
    active scan lines on the starfield. `navigation` `p2`
-   [nav-20-investigate-route-animation-performance](tasks/nav-20-investigate-route-animation-performance.md) -
    Investigate route animation performance. `navigation` `p2`
-   [nav-23-render-multiphase-jump-progress](tasks/nav-23-render-multiphase-jump-progress.md) -
    Render active route jump progress. `navigation` `p2`
-   [nav-24-render-completed-route-jumps](tasks/nav-24-render-completed-route-jumps.md) -
    Render completed route jumps. `navigation` `p2`
-   [nav-25-add-jump-route-preview](tasks/nav-25-add-jump-route-preview.md) - Add
    jump route preview. `navigation` `p2`
-   [nav-26-improve-route-path-card](tasks/nav-26-improve-route-path-card.md) -
    Improve route path card. `navigation` `p2`
-   [nav-27-move-jump-progress-to-navigation](tasks/nav-27-move-jump-progress-to-navigation.md) -
    Move jump progress to navigation. `navigation` `p1`
-   [nav-28-base-jumps-on-start-time](tasks/nav-28-base-jumps-on-start-time.md) -
    Base jump progress on start time. `navigation` `p1`
-   [nav-29-add-player-route-planning-abilities](tasks/nav-29-add-player-route-planning-abilities.md) -
    Add player route planning abilities. `navigation` `p2`
-   [nav-30-show-layered-scan-progress](tasks/nav-30-show-layered-scan-progress.md) -
    Show layered scan progress. `ui` `p2`
-   [nav-33-add-immediate-scan-stopping](tasks/nav-33-add-immediate-scan-stopping.md) -
    Add immediate route scan stopping through a shared cancellation API.
    `navigation` `p2`
-   [nav-34-end-routes-at-next-stop](tasks/nav-34-end-routes-at-next-stop.md) - End
    jump routes at the next stop. `navigation` `p2`
-   [nav-37-rebalance-navigation-computer-tiers](tasks/nav-37-rebalance-navigation-computer-tiers.md) -
    Rebalance navigation computer tiers. `navigation` `p2`
-   [nav-38-investigate-route-scan-work-carryover](tasks/nav-38-investigate-route-scan-work-carryover.md) -
    Investigate route scan work carryover. `navigation` `p2`
-   [sec-01-address-security-audit-findings](tasks/sec-01-address-security-audit-findings.md) -
    Address security audit findings. `dev` `p1`
-   [ship-01-add-ship-event-ledger](tasks/ship-01-add-ship-event-ledger.md) - Add a
    ship event ledger. `simulation` `p2`
-   [ui-01-add-tests-for-interactive-components](tasks/ui-01-add-tests-for-interactive-components.md) -
    Add tests for interactive ui components. `ui` `p2`
-   [ui-02-decide-fate-of-unused-exports](tasks/ui-02-decide-fate-of-unused-exports.md) -
    Decide fate of unused ui exports. `ui` `p2`
-   [ui-03-add-log-card-failed-treatment](tasks/ui-03-add-log-card-failed-treatment.md) -
    Add failed visual treatment to LogCard. `ui` `p2`
-   [ui-04-add-spacing-scale-to-tokens](tasks/ui-04-add-spacing-scale-to-tokens.md) -
    Add a spacing scale to ui tokens. `ui` `p3`
-   [ui-05-clean-up-ui-package-cruft](tasks/ui-05-clean-up-ui-package-cruft.md) -
    Clean up ui package cruft. `ui` `p3`

## Ideas

-   [actions-04-research-processor-owned-resolution](tasks/actions-04-research-processor-owned-resolution.md) -
    Research processor-owned action resolution. `dev` `p2`

## Done

-   [errors-05-explain-failed-ship-orders](tasks/errors-05-explain-failed-ship-orders.md) -
    Explain failed forecasts and ship orders. `ui` `p2`
-   [errors-04-preserve-navigation-error-details](tasks/errors-04-preserve-navigation-error-details.md) -
    Preserve navigation failures from Origin to the map. `navigation` `p1`
-   [errors-03-validate-client-error-inputs](tasks/errors-03-validate-client-error-inputs.md) -
    Validate client error inputs before display. `dev` `p1`
-   [errors-02-report-failed-action-writes](tasks/errors-02-report-failed-action-writes.md) -
    Report failed action writes through both entry points. `dev` `p1`
-   [actions-25-verify-ship-diagnostic-isolation](tasks/actions-25-verify-ship-diagnostic-isolation.md) -
    Verify ship diagnostic isolation and overhead. `testing` `p1`
-   [actions-24-connect-playtests-to-ship-diagnostics](tasks/actions-24-connect-playtests-to-ship-diagnostics.md) -
    Connect playtests to ship diagnostics. `testing` `p1`
-   [actions-23-explain-ship-action-calculations](tasks/actions-23-explain-ship-action-calculations.md) -
    Explain ship action calculations. `dev` `p1`
-   [actions-22-trace-ship-checkpoint-timing](tasks/actions-22-trace-ship-checkpoint-timing.md) -
    Trace ship checkpoint timing and outcomes. `dev` `p1`
-   [actions-21-normalize-ship-and-action-log-context](tasks/actions-21-normalize-ship-and-action-log-context.md) -
    Normalize ship and action log context. `dev` `p1`
-   [clock-06-verify-accelerated-gameplay](tasks/clock-06-verify-accelerated-gameplay.md) -
    Verify accelerated gameplay across clients. `testing` `p2`
-   [clock-05-control-local-game-speed](tasks/clock-05-control-local-game-speed.md) -
    Control local game speed through WP-CLI. `dev` `p2`
-   [clock-04-synchronize-bridge-game-time](tasks/clock-04-synchronize-bridge-game-time.md) -
    Synchronize Bridge views with game time. `ui` `p2`
-   [clock-03-expose-game-time-to-clients](tasks/clock-03-expose-game-time-to-clients.md) -
    Expose game time and checkpoint estimates. `rest` `p2`
-   [clock-02-advance-gameplay-on-game-time](tasks/clock-02-advance-gameplay-on-game-time.md) -
    Advance gameplay on game time. `simulation` `p2`
-   [clock-01-separate-queue-clock-domains](tasks/clock-01-separate-queue-clock-domains.md) -
    Separate gameplay deadlines from worker timing. `dev` `p2`
-   [dev-01-time-scale-constant](tasks/dev-01-time-scale-constant.md) - Introduce an
    Origin game clock. `dev` `p2`
-   [db-03-stop-on-unreadable-ship-state](tasks/db-03-stop-on-unreadable-ship-state.md) -
    Stop ship operations when state cannot be read. `dev` `p1`
-   [db-04-reject-failed-loadout-queries](tasks/db-04-reject-failed-loadout-queries.md) -
    Reject failed fitted component queries. `dev` `p1`
-   [db-05-preserve-drive-observations-on-failure](tasks/db-05-preserve-drive-observations-on-failure.md) -
    Remove jump-triggered drive detection. `dev` `p1`
-   [db-06-distinguish-navigation-database-failures](tasks/db-06-distinguish-navigation-database-failures.md) -
    Distinguish navigation failures from missing nodes and edges. `dev` `p2`
-   [db-07-reject-unreadable-action-history-pages](tasks/db-07-reject-unreadable-action-history-pages.md) -
    Reject unreadable action history pages. `dev` `p2`
-   [db-08-report-event-stream-read-failures](tasks/db-08-report-event-stream-read-failures.md) -
    Report failed event and cursor reads. `dev` `p2`
-   [db-01-survey-database-failure-handling](tasks/db-01-survey-database-failure-handling.md) -
    Survey database failure handling across Helm. `dev` `p2`
-   [db-02-reject-unverified-power-mode-changes](tasks/db-02-reject-unverified-power-mode-changes.md) -
    Reject power mode changes when the current action cannot be read. `dev` `p1`
-   [ability-13-verify-player-abilities-through-mcp](tasks/ability-13-verify-player-abilities-through-mcp.md) -
    Verify player abilities through MCP. `testing` `p1`
-   [ability-12-preview-known-jump-routes](tasks/ability-12-preview-known-jump-routes.md) -
    Preview an explicit jump route. `navigation` `p2`
-   [ability-11-read-private-drive-observations](tasks/ability-11-read-private-drive-observations.md) -
    Read private drive observations. `navigation` `p2`
-   [ability-10-search-visible-star-systems](tasks/ability-10-search-visible-star-systems.md) -
    Search visible stars by name or ID. `navigation` `p2`
-   [ability-09-list-private-navigation-discoveries](tasks/ability-09-list-private-navigation-discoveries.md) -
    List private navigation discoveries. `navigation` `p2`
-   [ability-08-swap-carried-ship-components](tasks/ability-08-swap-carried-ship-components.md) -
    Swap components from the hold. `dev` `p2`
-   [ability-07-inspect-loadout-and-spares](tasks/ability-07-inspect-loadout-and-spares.md) -
    Compare installed components and spares. `dev` `p2`
-   [ability-06-inspect-ship-cargo-hold](tasks/ability-06-inspect-ship-cargo-hold.md) -
    Inspect cargo and remaining capacity. `dev` `p2`
-   [ability-05-complete-system-scan-quotes](tasks/ability-05-complete-system-scan-quotes.md) -
    Expose retained system scan progress. `exploration` `p1`
-   [ability-04-select-route-scan-intensity](tasks/ability-04-select-route-scan-intensity.md) -
    Choose route scan intensity. `navigation` `p1`
-   [ability-03-preview-route-scan-costs](tasks/ability-03-preview-route-scan-costs.md) -
    Preview route scans with retained work. `navigation` `p1`
-   [ability-02-configure-owned-ship-settings](tasks/ability-02-configure-owned-ship-settings.md) -
    Configure an owned ship. `dev` `p1`
-   [ability-01-expand-ship-system-readings](tasks/ability-01-expand-ship-system-readings.md) -
    Expose effective ship system readings. `dev` `p1`
-   [scan-10-fix-focused-scan-progression](tasks/scan-10-fix-focused-scan-progression.md) -
    Keep both searches productive in one System Scan. `exploration` `p1`
-   [scan-21-verify-day-100-discovery](tasks/scan-21-verify-day-100-discovery.md) -
    Verify day 100 discovery across the game. `testing` `p1`
-   [scan-20-balance-continued-system-searches](tasks/scan-20-balance-continued-system-searches.md) -
    Balance continued searches across systems. `simulation` `p2`
-   [scan-19-show-current-deposit-reserves](tasks/scan-19-show-current-deposit-reserves.md) -
    Show saved discovery readings in the Bridge. `ui` `p1`
-   [scan-18-expose-known-deposit-reserves](tasks/scan-18-expose-known-deposit-reserves.md) -
    Verify remote reserves through REST and MCP. `exploration` `p1`
-   [scan-17-verify-concurrent-discovery-and-recovery](tasks/scan-17-verify-concurrent-discovery-and-recovery.md) -
    Verify concurrent discovery, recovery and retries. `testing` `p1`
-   [scan-15-track-active-system-supply](tasks/scan-15-track-active-system-supply.md) -
    Track active supply separately from pilot knowledge. `exploration` `p1`
-   [scan-24-limit-survey-reads-to-structural-keys](tasks/scan-24-limit-survey-reads-to-structural-keys.md) -
    Limit survey reads to structural keys. `exploration` `p2`
-   [scan-12-reuse-survey-candidates-per-checkpoint](tasks/scan-12-reuse-survey-candidates-per-checkpoint.md) -
    Reuse survey candidates within each checkpoint. `exploration` `p3`
-   [scan-23-look-up-recovery-targets-by-key](tasks/scan-23-look-up-recovery-targets-by-key.md) -
    Look up mining and salvage targets by discovery key. `exploration` `p2`
-   [ui-07-open-records-from-focused-scans](tasks/ui-07-open-records-from-focused-scans.md) -
    Open system records from a past System Scan. `ui` `p3`
-   [scan-16-resolve-continuous-focused-searches](tasks/scan-16-resolve-continuous-focused-searches.md) -
    Resolve repeated discoveries during one System Scan. `exploration` `p1`
-   [scan-14-generate-repeatable-system-finds](tasks/scan-14-generate-repeatable-system-finds.md) -
    Generate repeatable deposits and wrecks on demand. `exploration` `p1`
-   [scan-13-define-focused-search-progression](tasks/scan-13-define-focused-search-progression.md) -
    Define how focused searches progress. `exploration` `p1`
-   [nav-11-enforce-waypoint-visibility](tasks/nav-11-enforce-waypoint-visibility.md) -
    Add private node discoveries. `navigation` `p1`
-   [nav-55-verify-private-waypoint-discoveries](tasks/nav-55-verify-private-waypoint-discoveries.md) -
    Verify private waypoint discoveries. `testing` `p1`
-   [nav-54-refresh-private-maps-across-tabs](tasks/nav-54-refresh-private-maps-across-tabs.md) -
    Refresh private maps across tabs. `navigation` `p2`
-   [nav-53-sync-private-nodes-with-routes](tasks/nav-53-sync-private-nodes-with-routes.md) -
    Sync private nodes with routes. `navigation` `p1`
-   [nav-52-isolate-private-nodes-in-datacore](tasks/nav-52-isolate-private-nodes-in-datacore.md) -
    Isolate private nodes in Datacore. `navigation` `p1`
-   [nav-51-authorize-player-navigation-targets](tasks/nav-51-authorize-player-navigation-targets.md) -
    Authorize player navigation targets. `navigation` `p1`
-   [nav-50-scope-node-reads-to-pilots](tasks/nav-50-scope-node-reads-to-pilots.md) -
    Scope node reads to pilots. `rest` `p1`
-   [nav-49-verify-fresh-navigation-state](tasks/nav-49-verify-fresh-navigation-state.md) -
    Verify fresh navigation state. `navigation` `p1`
-   [nav-48-record-endpoints-with-edge-discoveries](tasks/nav-48-record-endpoints-with-edge-discoveries.md) -
    Record endpoints with edge discoveries. `navigation` `p1`
-   [nav-47-store-node-discoveries-per-pilot](tasks/nav-47-store-node-discoveries-per-pilot.md) -
    Store node discoveries per pilot. `navigation` `p1`
-   [shiplog-04-narrate-discoveries-from-public-facts](tasks/shiplog-04-narrate-discoveries-from-public-facts.md) -
    Narrate discoveries from public facts. `simulation` `p2`
-   [shiplog-08-recognize-shared-system-history](tasks/shiplog-08-recognize-shared-system-history.md) -
    Recognize shared system history. `simulation` `p2`
-   [shiplog-01-open-public-star-pages](tasks/shiplog-01-open-public-star-pages.md) -
    Open public star pages. `ui` `p1`
-   [datacore-02-capture-storage-contract-and-baseline](tasks/datacore-02-capture-storage-contract-and-baseline.md) -
    Capture Datacore behavior and reproduce tab divergence. `testing` `p1`
-   [datacore-03-open-indexeddb-and-preserve-transactions](tasks/datacore-03-open-indexeddb-and-preserve-transactions.md) -
    Prove native IndexedDB transactions and connection handling. `navigation` `p1`
-   [datacore-04-store-nodes-stars-and-metadata](tasks/datacore-04-store-nodes-stars-and-metadata.md) -
    Store the catalog and metadata in native object stores. `navigation` `p1`
-   [datacore-05-preserve-pilot-routes-and-pathfinding](tasks/datacore-05-preserve-pilot-routes-and-pathfinding.md) -
    Index pilot routes and preserve pathfinding. `navigation` `p1`
-   [datacore-06-publish-navigation-snapshots-atomically](tasks/datacore-06-publish-navigation-snapshots-atomically.md) -
    Publish complete navigation snapshots atomically. `navigation` `p1`
-   [datacore-01-share-persistent-cache-across-tabs](tasks/datacore-01-share-persistent-cache-across-tabs.md) -
    Coordinate Datacore refreshes and updates across tabs. `navigation` `p1`
-   [datacore-07-retire-sqlite-and-worker-assets](tasks/datacore-07-retire-sqlite-and-worker-assets.md) -
    Retire the SQLite runtime and worker assets. `dev` `p1`
-   [datacore-08-verify-indexeddb-parity-and-recovery](tasks/datacore-08-verify-indexeddb-parity-and-recovery.md) -
    Verify cross-tab consistency and recovery. `testing` `p1`
-   [nav-58-preserve-catalog-when-opening-settings](tasks/nav-58-preserve-catalog-when-opening-settings.md) -
    Preserve the catalog when opening Settings. `navigation` `p2`
-   [nav-45-load-versioned-catalog-in-bridge](tasks/nav-45-load-versioned-catalog-in-bridge.md) -
    Load the versioned catalog in the Bridge. `navigation` `p2`
-   [nav-44-separate-catalog-and-route-sync](tasks/nav-44-separate-catalog-and-route-sync.md) -
    Separate catalog and route sync. `navigation` `p2`
-   [nav-42-publish-versioned-star-catalog-manifests](tasks/nav-42-publish-versioned-star-catalog-manifests.md) -
    Publish versioned star catalog manifests. `navigation` `p2`
-   [nav-43-decode-and-validate-star-catalogs](tasks/nav-43-decode-and-validate-star-catalogs.md) -
    Decode and validate star catalogs. `navigation` `p2`
-   [nav-41-generate-origin-star-catalog-snapshots](tasks/nav-41-generate-origin-star-catalog-snapshots.md) -
    Generate Origin star catalog snapshots. `navigation` `p2`
-   [nav-40-define-star-catalog-wire-format](tasks/nav-40-define-star-catalog-wire-format.md) -
    Define the star catalog wire format. `navigation` `p2`
-   [actions-09-reject-unsaved-queue-claims](tasks/actions-09-reject-unsaved-queue-claims.md) -
    Reject unsaved queue claims. `dev` `p1`
-   [actions-08-guard-reclaimed-mining-checkpoints](tasks/actions-08-guard-reclaimed-mining-checkpoints.md) -
    Prevent duplicate mining awards after claim takeover. `dev` `p1`
-   [actions-10-order-overdue-recovery-checkpoints](tasks/actions-10-order-overdue-recovery-checkpoints.md) -
    Order overdue recovery checkpoints by due time. `dev` `p1`
-   [actions-16-separate-retries-from-game-time](tasks/actions-16-separate-retries-from-game-time.md) -
    Separate technical retries from game time. `dev` `p1`
-   [actions-17-run-ship-actions-directly](tasks/actions-17-run-ship-actions-directly.md) -
    Run ship actions directly through WP-CLI. `dev` `p1`
-   [actions-18-diagnose-and-resume-blocked-actions](tasks/actions-18-diagnose-and-resume-blocked-actions.md) -
    Diagnose and resume blocked actions. `dev` `p1`
-   [actions-19-configure-direct-ship-worker](tasks/actions-19-configure-direct-ship-worker.md) -
    Configure the direct ship worker. `dev` `p1`
-   [actions-20-verify-direct-ship-queue](tasks/actions-20-verify-direct-ship-queue.md) -
    Verify the direct ship queue. `testing` `p1`

-   [scan-08-retry-contended-system-scan-checkpoints](tasks/scan-08-retry-contended-system-scan-checkpoints.md) -
    Preserve system scan checkpoints during database contention. `exploration` `p2`
-   [scan-07-playtest-system-discovery-prototype](tasks/scan-07-playtest-system-discovery-prototype.md) -
    Validate and play the complete discovery loop. `testing` `p2`
-   [scan-01-define-initial-system-discoveries](tasks/scan-01-define-initial-system-discoveries.md) -
    Define the first useful system discoveries. `exploration` `p2`
-   [scan-02-model-seeded-system-discovery-state](tasks/scan-02-model-seeded-system-discovery-state.md) -
    Separate seeded contents, private discoveries, and shared consumption.
    `exploration` `p2`
-   [scan-03-add-player-system-survey-actions](tasks/scan-03-add-player-system-survey-actions.md) -
    Add timed player system surveys. `exploration` `p2`
-   [scan-04-list-known-system-discoveries](tasks/scan-04-list-known-system-discoveries.md) -
    Show known system discoveries in a table. `ui` `p2`
-   [scan-05-mine-shared-resource-deposits](tasks/scan-05-mine-shared-resource-deposits.md) -
    Mine one shared deposit safely. `exploration` `p2`
-   [scan-06-salvage-existing-derelict-components](tasks/scan-06-salvage-existing-derelict-components.md) -
    Recover an existing module from a persistent wreck. `exploration` `p2`

-   [broadcast-07-integrate-pusher-publishing-and-authorization](tasks/broadcast-07-integrate-pusher-publishing-and-authorization.md) -
    Integrate Pusher publishing and WordPress channel authorization. `dev` `p1`
-   [broadcast-08-add-echo-delivery-and-recovery](tasks/broadcast-08-add-echo-delivery-and-recovery.md) -
    Add Echo delivery, catch-up, and configuration-based transport selection. `ui`
    `p1`
-   [broadcast-09-verify-websocket-fallback-and-operation](tasks/broadcast-09-verify-websocket-fallback-and-operation.md) -
    Verify optional WebSocket delivery and document operation. `testing` `p1`
-   [broadcast-06-create-helm-reverb-relay](tasks/broadcast-06-create-helm-reverb-relay.md) -
    Create the separate Helm Reverb relay. `dev` `p1`
-   [nav-35-add-sensor-module-power-scaling](tasks/nav-35-add-sensor-module-power-scaling.md) -
    Add sensor module power scaling to route scans. `navigation` `p2`
-   [actions-03-standardize-multiphase-processing](tasks/actions-03-standardize-multiphase-processing.md) -
    Standardize multiphase action processing. `dev` `p1`
-   [actions-05-evaluate-overdue-phase-catchup](tasks/actions-05-evaluate-overdue-phase-catchup.md) -
    Add locked overdue phase draining. `dev` `p1`
-   [broadcast-01-add-event-outbox](tasks/broadcast-01-add-event-outbox.md) - Add a
    broadcast event outbox. `dev` `p1`
-   [broadcast-02-publish-ship-events](tasks/broadcast-02-publish-ship-events.md) -
    Publish ship broadcast events. `dev` `p1`
-   [broadcast-03-poll-events-with-heartbeat](tasks/broadcast-03-poll-events-with-heartbeat.md) -
    Poll broadcast events with heartbeat. `dev` `p1`
-   [broadcast-05-align-ship-state-resource](tasks/broadcast-05-align-ship-state-resource.md) -
    Align ship state resource serialization. `rest` `p3`
-   [nav-22-wire-route-aware-jump-ui](tasks/nav-22-wire-route-aware-jump-ui.md) -
    Wire route-aware jump draft UI. `navigation` `p2`
