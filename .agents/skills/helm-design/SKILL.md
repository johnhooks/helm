---
name: helm-design
description: >-
    Plan, build, critique or refine Helm's player-facing UI, including Bridge
    screens, shared components, Storybook, visual instruments, maps and ship
    views. Use for interaction and visual design, including design reviews.
---

# Design for the returning pilot

A pilot may have been away for hours. Start with the decision they need to
make now. What changed? Can the ship keep going? What would the next action
cost? Put the answer beside the relevant control. Let the pilot inspect the
evidence and return without losing their target, selection or unfinished draft.

Read the [design system](../../../docs/design-system.md) and inspect the
nearest shipped screen and its component stories. Pick the part worth
preserving and name the problem a change would solve. The examples below
are starting points. Let a better interaction earn a change to the pattern.

## Compose the screen

-   Keep the Bridge dark and quiet. Borrow LCARS color, condensed labels,
    glyphs and selective curves. Give the subject room. Start with alignment,
    space and fine rules to group content. A new panel or frame should make
    a relationship clearer. Keep the sky open.
-   Use the existing [tokens](../../../resources/packages/ui/src/styles/tokens.css)
    and [tones](../../../resources/packages/ui/src/styles/tones.css). Let warm
    text and muted labels do most of the work. Repeat a system's tone and
    glyph where the same system appears. Pair important color changes with
    words, shape or position. Reserve motion for activity or a change of state.
-   Follow the [typography guidance](../../../docs/design-system.md#typography).
    Compact labels, units and secondary annotations may use 9–11px when
    legible. Use 12px or larger for explanations and ordinary controls.
    Check that the reading a pilot needs to act on stands out at a glance.
-   In a shell view use a compact page `TitleBar` with one heading. Give
    the primary name or reading more weight than the category. Use
    [Readout](../../../resources/packages/ui/src/components/readout/readout.tsx)
    with numeric values, a separate muted `unit` and the
    [shared abbreviations](../../../docs/ui/abbreviations.md). Preserve the
    distinction between zero, unknown, forecast and confirmed.
-   Lead with current work. Keep history easy to compare across rows. Put
    secondary measurements and paths in a disclosure. Use contextual controls
    near the target and compact dialogs for focused decisions. Preserve focus
    and a clear way back.

## Compare against a real example

-   [Star map](../../../docs/images/star-map.png). The route, ship and target
    explain the action. Let one instrument change with the action. Keep
    [route state](../../../docs/design/starmap-edges.md)
    distinct from selection and hover. For system records, show order and
    relationships with a compact strip of glyphs when distances add little.
-   [Timeline](../../../docs/images/timeline.png). Compare the live
    [Flight log stories](../../../resources/packages/bridge/src/stories/ship-actions/flight-log.stories.tsx).
    For a scan, put chance, cost and next check together. Keep work distinct
    from chance. On failure, show the reason, time, energy and retained gains.
    The map notice should agree with the expanded entry. A timer reaching zero
    waits for the server. Keep unrecorded metrics in illustrative stories.
-   [Meridian](../../../docs/images/loadout.png). In
    [Explorer loadout](../../../resources/packages/bridge/src/stories/ship-loadout/ship-loadout.stories.tsx),
    select a system and preview a replacement. The silhouette, product name,
    selected tone and comparison values change together. Keep the ship large
    enough to recognize the part and the numbers easy to compare. Drawing
    and Lit share a side elevation and retain the camera when switching.

## Evolve the library

Look in [@helm/ui](../../../resources/packages/ui/src/index.ts) first.
Add a reusable variant or primitive and its representative stories there
before composing a screen. Keep game rules and persistence with the caller.
Use `@helm/shell` for connected compositions and the renderer packages for
the map and ship. Keep speculative layouts in **Design Explorations**.

Compare the change against the current design with the same data and viewport.
Use `bun run storybook` for isolated states. Walk the affected interaction in
context, including a narrow width or constrained WordPress viewport. Try
realistic labels and a state that changes the decision, such as insufficient
power. Check keyboard access, visible focus, readable contrast, reduced motion
and whether a live update disrupts the task. Document a lasting new convention
in the design system when it is adopted.
