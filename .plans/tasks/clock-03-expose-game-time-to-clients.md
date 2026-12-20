---
status: done
area: rest
priority: p2
depends_on:
    - clock-02-advance-gameplay-on-game-time
---

# Expose game time and checkpoint estimates

## Problem

Clients currently read a checkpoint as a real UTC appointment. At 60× that can leave
a pilot waiting an hour for a minute of real work.

## Proposed solution

Give the Bridge, REST, WordPress abilities and MCP a consistent sample of server
time, game time and speed. Preserve game deadlines and duration fields. Distinguish
an estimated real wait from a guarantee of resolution. Recompute estimates after a
speed change. Keep clock controls private.

Supply the current clock at page load and on relevant ability reads. Keep Heartbeat
and WebSocket delivery on their usual real-time schedules. Check response schemas,
REST links and owner checks. Verify the same order through REST and authenticated
MCP, including a due but unresolved action.

## Verification

453 tests passed. REST and abilities returned matching action samples. The same
order showed 300 seconds at 1×, five at 60× and zero when due without resolving it.
Broadcast projections use the same resource. Live MCP verification follows in
CLOCK-06.
