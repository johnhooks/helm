---
status: done
area: testing
priority: p1
depends_on:
    - ability-02-configure-owned-ship-settings
    - ability-04-select-route-scan-intensity
    - ability-05-complete-system-scan-quotes
    - ability-08-swap-carried-ship-components
    - ability-09-list-private-navigation-discoveries
    - ability-10-search-visible-star-systems
    - ability-11-read-private-drive-observations
    - ability-12-preview-known-jump-routes
---

# Verify player abilities through MCP

## Problem

A passing PHP test does not show that a pilot can discover and call the same
operation through an authenticated client, or that another pilot's records stay
private across the whole flight.

## Proposed solution

Run the [milestone flight](../player-abilities.md#verification-flight) against a
local Origin with two player accounts. Compare Bridge results, WordPress Abilities
REST and actual MCP calls under equivalent starting conditions. Record the setup,
results and limitations in the milestone.

## Acceptance criteria

-   Compare registered abilities, advertised tool names and schemas. Exercise every
    changed operation and check anonymous, wrong-owner and stale requests.
-   Verify error results, annotations and read-only behavior. With the adapter
    absent or Helm's server disabled, WordPress abilities still work.
-   Record the end-to-end results, resolve discrepancies and reconcile the developer
    reference and proposal. Keep credentials and private logs out of version
    control.

## Verification

Verified the full two-pilot flight through authenticated MCP, Abilities REST and the
Bridge. All 27 names, schemas and annotations agreed. The independent plugin and
site suites, JS suite, static checks, build and clean installation checks passed.
See
[local results and limitations](../player-abilities.md#local-verification-results)
for details.
