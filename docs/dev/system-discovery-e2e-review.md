# System discovery end-to-end review

Tested against `https://helm.lndo.site` on 2026-12-01, using two temporary
subscriber accounts, two fitted ships, two dedicated systems, and a shared derelict.
The existing player's ship and discoveries were not used as fixtures.

Most scan and recovery checkpoints were made due explicitly, then claimed and
resolved through the production repositories and action resolver. This exercises
real SQL transactions and WebSocket delivery without waiting hours. The low-power
mining case was left to the normal local cron schedule. No global gameplay clock was
accelerated.

## Findings fixed

### Ship lookup ignored ownership

`ShipPost::findForUser()` passed `post_author` to `get_posts()`. WordPress did not
apply that owner filter, so both test pilots received the newest ship's ID. The
first pilot's bridge failed because REST correctly rejected access to the other
pilot's ship.

Changed the query to use `author`. Added coverage for multiple owners, multiple
ships belonging to one owner, a newer unowned wreck, and a user without a ship. Both
test accounts subsequently loaded their own ships. Cross-owner exploration requests
still returned 403.

Evidence:
`artifacts/system-discovery-e2e/screenshots/issue-001-wrong-owner-ship.png`.

### Embedded systems corrupted the client loadout

A ship refresh after stopping a scan returned the WordPress embedded collection as
`_embedded['helm:systems'] = [[component, ...]]`. The client expected a flat list
and stored the enclosing array as a component. Required-slot lookup then failed and
the bridge lost its ship link. The problem could also surface during initial
loading, depending on the order of responses.

Corrected the response type and flattened the linked collections before storing
systems. Updated client fixtures to use the real WordPress shape and added a server
integration test for that shape. Subsequent scan and recovery stops retained all
five fitted slots and a working bridge.

Evidence: `artifacts/system-discovery-e2e/screenshots/issue-002-post-stop-link.png`
and `screenshots/05-stop-keeps-ship-link.png` under the same artifact directory.

## Manual checks

| Flow                                   | Result                                                                                                                                                                                                                                        |
| -------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Fresh pilot and empty system knowledge | Bridge loads the pilot's own ship. Star context menu opens an empty discovery modal without revealing seeded contents.                                                                                                                        |
| Broad survey                           | Starts through the modal, disables conflicting controls, and reveals a planet at a committed checkpoint.                                                                                                                                      |
| Resource focus                         | Selects the backend resource profile and reveals a shared ore pocket.                                                                                                                                                                         |
| Salvage focus                          | Reveals the persistent derelict and its available module.                                                                                                                                                                                     |
| Live updates                           | Open modal, timeline, cargo observations, and action status update through WebSockets without a page reload.                                                                                                                                  |
| Stop scanning                          | UI stops the action, retains committed findings and study work, and restores ship availability. Refetch does not corrupt the loadout.                                                                                                         |
| Private knowledge                      | Pilot B's resource scan does not reveal Pilot A's planet finding. Each pilot has separate recorded observations.                                                                                                                              |
| Repeated mining                        | Pilot A collected 20 units over earlier cycles. Pilot B acquired the final 5 from a 25-unit fixture. Pilot A stopped on its next checkpoint with its earlier 20 intact and no additional charge or reward.                                    |
| Concurrent salvage                     | Two independent PHP processes resolved each pair of acquisition cycles against one wreck. The three original inventory IDs were awarded once each, split 2 and 1 between pilots. Both actions stopped at exhaustion and retained prior items. |
| Full cargo                             | Recovery stopped with `cargo_full`, without consuming the target or adding a reward.                                                                                                                                                          |
| Power limit and cron                   | A mine launched with approximately 2.1 MJ. The normal scheduled processor completed its first acquisition and stopped with `power_depleted` before funding another cycle. The browser received the terminal result.                           |
| Stop recovery                          | UI stopped mining after earned cycles. The final result retained 20 units, two completed cycles, and 6 MJ prepaid, including the unfinished next cycle.                                                                                       |
| Remote observations                    | After moving the test ship, the previously scanned system remained readable through its context menu. Scanning and recovery controls were disabled.                                                                                           |
| Validation and authorization           | Unsupported focus, extra parameters, and a wrong origin returned the common error format. Another pilot's ship returned 403.                                                                                                                  |
| Route scan regression                  | Authenticated preview returned chance, draw, and ship-power samples without creating an action. A route scan could start, render in the timeline, and stop through the cancellation endpoint.                                                 |
| Responsive modal                       | Checked at 390 × 844. The modal scrolls vertically, its discovery table scrolls horizontally, and recovery can be stopped from the timeline after closing it.                                                                                 |
| Timeline identity                      | Repeated acquisitions update the existing action card rather than adding a card for every cycle.                                                                                                                                              |

Fixture setup changed retained study work and reserves only in the dedicated test
systems. Fixture-induced availability changes intentionally left prior observations
stale, exercising the distinction between private knowledge and current shared
state.

## Known deferred behavior

The route-scan card's Cancel button still has no handler. This matches the
repository's documented deferred UI cancellation work and was not changed during
this review. Route cancellation was verified through the existing REST endpoint.
Jump cancellation remains unsupported, and no new jump-cancellation semantics were
introduced.

Mining and salvage still use short 60-second prototype cycles. Day-scale mining
balance, broader content, and simulation save/load remain follow-up work. Jumps,
scan module comparisons, power accounting, and action failure paths are additionally
covered by the automated suites; not every automated case was repeated manually in
the browser.

## Validation and cleanup

-   987 PHP tests and 1,195 JavaScript tests pass.
-   All 26 Playwright tests pass.
-   PHPStan, PHP lint, JavaScript lint, TypeScript, and the production build pass.
-   The ten-action system-discovery CLI scenario passes with the same production
    handlers and memory repository substitutions.
-   A fresh browser reload after the fixes has no uncaught page errors.
-   Temporary accounts, ships, inventory, discoveries, scan work, actions,
    broadcasts, systems, and authentication files are removed after testing.

Local screenshots and before-cleanup action snapshots are stored in the ignored
`artifacts/system-discovery-e2e/` directory. Those artifacts contain only the
temporary playtest world. No changes are committed by this review.
