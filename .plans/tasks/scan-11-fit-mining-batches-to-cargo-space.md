---
status: draft
area: exploration
priority: p2
---

# Fit mining batches to available cargo space

## Problem

In the
[near-full-hold playtest](../../tests/_data/scenarios/system-scan-playtests/README.md),
a ship with room for seven ore units prepaid 2 MJ for a ten-unit batch, received
nothing and reported `cargo_full`. One-unit batches filled the same space. The API
accepts smaller quantities, but the bridge shows neither free volume nor a
batch-size control.

## Proposed solution

Show used and available hold volume and let the pilot choose a per-cycle quantity
that fits before paying. Base the estimate on the same cargo accounting used at
recovery, including loose equipment. Explain when the selected batch is too large
and when even one unit cannot fit. Recheck capacity and shared reserves at each
checkpoint.

Verify that a pilot can use all seven remaining spaces through the bridge without
first paying for a failed cycle. Keep contested cycle costs unchanged.
