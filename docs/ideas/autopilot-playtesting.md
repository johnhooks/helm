# Autopilot Pilots for Local Playtesting

Run real AI pilots against the local game to see how exploration, scanning, mining,
and salvage behave over time. Give an agent a ship at regular intervals, let it
inspect the world through player abilities, and let it decide what to do.

This is an idea document. The model connection is configured locally; the pilot
runner, scheduling, memory, and reporting described here are not implemented. Start
with a few pilots before expanding toward thirty.

## What We Want to Learn

Pilots share the same world and compete for the same deposits and wrecks. Their
knowledge stays private, just as it does for human players. They should encounter
the ordinary costs of poor equipment choices, empty searches, stale observations,
full cargo holds, and other ships arriving first.

These are model-driven players, making decisions through the Abilities API.
Different instructions can encourage cautious exploration, persistent scanning,
mining, or salvage. Avoid giving them hidden thresholds or privileged world data.

This tests gameplay and whether the abilities provide enough information to play.
Human playtesting still determines whether waiting and using the interface feel
worthwhile. Automated pilots also provide no evidence that the visual UI works.

## Use the WordPress AI Building Blocks

The local WordPress installation already includes the PHP AI Client and its
WordPress wrapper. The official OpenAI provider supplies the model connection. The
shared site credential comes from the ignored root `.env` file; pilots do not need
separate provider credentials. See the
[local setup](../dev/getting-started.md#local-ai-credentials).

WordPress already connects the client to registered abilities:

-   `wp_ai_client_prompt()->using_abilities(...)` converts explicitly selected
    abilities into model function declarations, including their descriptions and
    input schemas.
-   `WP_AI_Client_Ability_Function_Resolver` executes model requests against an
    explicit allowlist and creates function-response messages.
-   Execution goes through `WP_Ability::execute()`, retaining validation and
    permission checks for the current WordPress user.

The API key does not automatically expose every ability. Pass the selected Helm
player abilities to both the prompt builder and the resolver. Local PHP execution
can use the same abilities exposed through MCP without HTTP requests back to the
site. No additional integration plugin is required for that bridge.

Use GPT-6 Luna (`gpt-6-luna`) as the initial candidate. It supports function calling
through the Responses API, which the installed OpenAI provider uses. Verify a
complete tool-call round trip before choosing reasoning settings or assuming a
provider model listing is sufficient.

Official references:

-   [Abilities on a prompt](https://developer.wordpress.org/reference/classes/wp_ai_client_prompt_builder/using_abilities/)
-   [Ability function resolver](https://developer.wordpress.org/reference/classes/wp_ai_client_ability_function_resolver/)
-   [Luna model capabilities and pricing](https://developers.openai.com/api/docs/models/gpt-6-luna)

## A Pilot Turn

1. Claim the pilot's turn so two workers cannot operate the same pilot at once.
2. Set the WordPress user to the pilot and load their ship assignment, instructions,
   and previous notes.
3. Supply those instructions, the current game time, and allowed abilities to the
   model. Let it inspect the ship, current action, discoveries, and cargo.
4. Execute its ability calls, append the model message and function responses to the
   conversation, and request the next response.
5. Finish when the model concludes its turn or reaches a configured limit.
6. Save its notes and the turn record. Restore the previous WordPress user even if
   the turn fails, and release the claim.

Waiting is a valid decision. An active scan does not require a new action at every
check. The agent can leave it running, stop it when appropriate, or choose a new
operation once the ship is available. Jump cancellation remains unsupported.

Only execute normal player operations. Do not expose simulator, administrative,
database, or arbitrary code execution tools. A rejected action should return its
ordinary error to the model so it can reassess. An uncertain submission outcome
requires inspecting the current action before submitting again.

## Scheduling and Execution

Use real cron and Action Scheduler for recurring pilot checks, independently of page
visits. Schedule checks in real time; game time may be accelerated locally. Keep the
pilot cadence configurable and record the acceleration used in a run.

The scheduled check queues a bounded pilot turn. Model requests must not run inside
the ship-action processing transaction or hold ship locks while waiting for a
response. Initially a dedicated CLI worker can consume pilot jobs, keeping slow
model calls from delaying the game action queue.

Stagger pilots instead of waking all thirty together. Limit simultaneous turns,
model rounds, executed calls, output tokens, request duration, and total spend. Keep
experiments local and explicitly enabled, with a simple pause control. Action
completion could later trigger an earlier check, but regular scheduled turns are the
first experiment.

## Pilot Memory and Observability

Each pilot has a WordPress identity, a ship, instructions, and short persistent
notes: current goal, recent observations, and what they intend to check next. Start
each turn with those notes rather than replaying an ever-growing history. Fresh
ability reads remain authoritative; old notes and recorded availability may be
stale. Embeddings are unnecessary for this first version.

Keep an inspectable turn log with real and game timestamps, model/settings, ability
calls and results, failures, token usage, reported cost where available, and a short
decision summary. Record the agent's stated reason, not private model reasoning.
Never include provider credentials in those records.

Relate turns to resulting action IDs so we can measure time to discoveries and
recoveries, time spent searching without findings, energy depletion, cargo growth,
resource contention, idle time, and repeated unsuccessful decisions. Separate agent
mistakes from missing abilities, gameplay limitations, and server processing
failures. Model decisions will not be perfectly reproducible; preserve enough
context to explain what happened.

For the server side, see [ship action diagnostics](ship-action-diagnostics.md).
Compare the pilot’s observations with the work performed between turns, keeping
hidden search thresholds and other pilots’ state out of the pilot’s instructions.

## First Experiment

Start with one new test account and ship, leaving the human player's ship under
human control. Manually run one agent turn and inspect the actual tool calls. Then
enable scheduled turns and observe a complete survey, focused search, and recovery
sequence before expanding to several competing pilots.

Check ability coverage first. Cargo now has a separate REST endpoint and needs a
player ability. Ensure focused system scanning, stop operations, power status,
action progress, and discovery records are accurately described and available. Use
registered ability schemas directly so an old MCP client tool listing does not
determine what the local runner sees.

Begin with explicit turn and spend caps. Measure real token use and decision quality
before estimating the cost of thirty pilots. Collect limitations rather than quietly
giving agents extra privileges or changing gameplay to help them.

Open decisions include the first check interval, worker and log storage, memory
update format, pilot instructions, and whether the runner belongs in a separate
local plugin or a development-only Helm module. This experiment does not settle the
player-facing [onboard automation](automation-compute.md) design or its in-game
compute costs. The earlier [AI crew ideas](wp-abilities-api.md) provide additional
context.
