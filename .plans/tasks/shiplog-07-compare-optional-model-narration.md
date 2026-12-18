---
status: draft
area: simulation
priority: p3
depends_on:
    - shiplog-04-narrate-discoveries-from-public-facts
---

# Compare optional model narration

## Problem

A more varied voice might improve a busy log. It can also introduce false
claims, repetitive language, latency and a recurring cost for the host.

## Proposed solution

Compare the procedural narrator with an optional WordPress model provider
using the same private set of sanitized story inputs. Read a full page of
entries in sequence. Include a routine visit that should never invoke
either narrator.

Keep this experiment separate from public delivery. Decide whether the
quality gain justifies an opt-in integration and a spending limit.

## Acceptance criteria

-   Record factual errors, repeated phrases, voice consistency, latency
    and cost per accepted entry, including failed generations.
-   Reject invented facts. Exercise missing credentials, a timeout and
    empty output with the procedural fallback.
-   Report projected cost from qualifying entries, excluding routine traffic.
    The milestone can ship with procedural narration alone.
