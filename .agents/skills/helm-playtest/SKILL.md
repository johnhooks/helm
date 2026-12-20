---
name: helm-playtest
description: >-
    Orchestrate live Helm gameplay tests with independent Luna pilots over
    authenticated MCP. Use for agent play sessions, missions and debriefs. Use
    helm-test for automated suites and helm-bench for benchmarks.
---

# Run a Helm playtest

Read the [roster and setup](references/setup.md). Use the requested pilots and round
limit. With no explicit scope, start with two contrasting pilots for three rounds.
State the gameplay question and the scope. A request to prepare or review a playtest
alone does not authorize live orders.

## Set up

-   Use the designated local Origin. Check its actual plugin revision, worker health
    and `wp helm clock status`. Keep the current speed unless asked to change it.
    Record and restore temporary changes unless the user wants them left on.
-   Reset the local database before each new playtest, even with active orders. Skip
    backups and confirmation. Restore the requested clock speed and run the
    [seeder](scripts/seed.php) once for the roster. Only reuse the world when
    explicitly continuing a session or testing existing state. Never substitute an
    administrator.
-   Verify each connection with `helm-list-ships` and `helm-inspect-ship`. Require
    distinct owned ships and the same Origin speed. Note starting positions, active
    orders, relevant cargo and discoveries. Keep passwords and authentication
    headers out of prompts and reports.

For a diagnostic run, follow the
[capture guide](../../../docs/dev/ship-action-diagnostics.md#correlating-a-playtest).
Use the same run ID for the private decision directory, web process and worker. Keep
diagnostic evidence out of pilot prompts.

## Give each pilot a seat

Spawn one agent per pilot with `model: "gpt-6-luna"` and `fork_turns: "none"`. Use
the pilot ID as its task name. If Luna is unavailable, report the blocker before
substituting a model. Give each agent its own profile, connection path,
[MCP client](scripts/mcp.mjs) instructions, the
[pilot’s manual](../../../docs/user/README.md), round budget and any player-visible
scenario. Pass the actual manual path to each agent. If it cannot read the checkout,
supply the same chapters as text. Keep the evaluation question and other pilots'
state private.

Give each agent this instruction, adjusted for the requested permissions.

> Before your first turn, read the pilot’s manual index and the flight chapters
> relevant to your mission. You can consult the manual again during play. Play one
> turn as your pilot. Learn from the MCP tools and your own observations. Use only
> your assigned connection. Read your ship and any active or recently finished
> order. Choose one move or deliberately wait. You can inspect and preview freely.
> If a call rejects your input, check the tool schema before giving up. Submit at
> most one state-changing call this turn. Report your observation, decision, brief
> player-facing reason, expected result, action ID if any and anything confusing.
> Stop until the next turn. Do not inspect implementation files, other pilots, logs
> or the database. Do not use the simulator, write strategy scripts or edit the
> game.

## Run and debrief

1. One round gives each pilot one model decision. Use follow-up turns on the same
   agents. If slots are limited, rotate groups within the round and vary who goes
   first. Complete the round before advancing. Record missed turns separately. A
   script may transport calls and collect evidence. Never count scripted moves,
   polls or worker ticks as model decisions.
2. Use `real_seconds_until_checkpoint` to avoid polling when everyone is waiting.
   Zero means due. Confirm the actual result. After a timeout or conflict, have the
   pilot reread ship and action history before another submission. Stop an affected
   pilot on uncertain ownership, repeated transport failure or an ambiguous write
   that cannot be reconciled.
3. Keep a private log per pilot under `tmp/agentic/runs/<run>/` with round, game
   time, location, charge, order, decision and later outcome. Capture moments when a
   pilot changed plans or could not find a needed fact. Avoid steering pilots toward
   coverage targets.
4. At the limit, stop submitting orders. Reconcile final history, location, cargo
   and equipment via MCP. Let pilots answer their profile questions. Report the
   model, revision, speed, elapsed game time, turns and orders separately. Summarize
   each mission and evidence of friction. Distinguish game balance, missing
   information, agent mistakes and infrastructure failures. Include unfinished
   actions and the smallest useful follow-up experiment.
