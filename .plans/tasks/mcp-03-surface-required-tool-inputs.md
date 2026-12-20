---
status: draft
area: testing
priority: p1
---

# Show required inputs before pilots call tools

## Problem

In six pilot turns on `4910d51`, the adapter recorded 13 input rejections across 10
tools. Pilots passed `ship_id` to `helm-list-known-nodes`, omitted it from
`helm-list-actions` and tried to inspect a system without its `node_id`. In an
earlier read-only flight Zenith identified Sirius after a reminder to look up the
schema.

The [playtest client](../../.agents/skills/helm-playtest/scripts/mcp.mjs) reduces
the initial tool list to names. Full schemas are available one tool at a time. The
250-round harness filled in common IDs, so its success rate cannot tell us how easy
those inputs are to discover.

## Proposed solution

Give pilots a compact way to see a tool's purpose, required fields and allowed
choices before calling it. Distinguish player-wide reads, ship operations and node
lookups. Help a pilot recover from a rejected input by pointing to the relevant
schema. Keep the published ability schemas authoritative.

## Acceptance criteria

-   From a subscriber connection, identify the current system, review action
    history, search by name and list private discoveries without supplied IDs. An
    empty private node list must still allow identification of a public star.
-   Repeat with two fresh pilots and record input rejections by tool, separately
    from permission denials and gameplay conflicts. Do not silently fill in
    arguments, retry orders or include credentials in reports.
