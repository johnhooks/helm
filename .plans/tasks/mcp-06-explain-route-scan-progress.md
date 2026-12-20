---
status: draft
area: navigation
priority: p2
---

# Explain changing route scan odds through MCP

## Problem

Kestrel and Zenith reported that route scans appeared to lose progress in the
250-round flight. In a shorter run Kestrel contrasted a high forecast over twelve
hours with a very low first check. These observations involve different measures.
The long flight also condensed the action response.

## Proposed solution

Help a pilot distinguish cumulative forecast probability, the chance at the next
check, sweep phase and work on the current leg. Explain why a missed crest can
reduce work and why discovering a waypoint starts a fresh leg. Check the
[current rules](../../docs/dev/route-scan-work.md) against actual MCP responses.
Keep balance and [carryover policy](nav-38-investigate-route-scan-work-carryover.md)
separate from this wording and presentation work.

## Acceptance criteria

-   Compare a preview with the first live check, a missed crest, a waypoint and a
    retry after power loss. A pilot can tell which work survived and whether a
    connection was gained without private logs or random rolls.
-   Check that the same explanation holds at normal and accelerated speed.
    Distinguish game time from real seconds until the next check.
