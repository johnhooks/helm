---
name: helm-js-review
description: >-
    Review Helm JavaScript, TypeScript and React changes, including Bridge routing,
    WordPress stores, DataCore, live updates, shared UI, rendering and browser
    tests. Use for frontend reviews, convention checks and self-review before
    handoff.
---

# Review Helm JavaScript and TypeScript

Start with one player interaction. Trace it from navigation or an event through the
component, store, network or worker, and back to the visible result. Read the
callers and nearby tests. Apply the
[project review guidance](../../../AGENTS.md#code-review) and only the checks
relevant to the change.

## Follow ownership and loading

-   [TanStack Router](../../../resources/packages/bridge/src/router.tsx) owns Bridge
    navigation. Check a direct visit, in-app navigation and Back. Preserve WordPress
    admin parameters, the encoded `path`, fullscreen state and the shared ship
    session. A screen may open before the map has ever mounted.
-   Trace shared records through
    [WordPress data](../../../docs/dev/wordpress-data.md). Use `useSelect`,
    `useSuspenseSelect` and `useDispatch` in React. Thunks can use their registry.
    Follow the selector name and arguments into its resolver, reducer and
    invalidation. Check that derived references stay stable and a late response
    belongs to the selected ship. Avoid mirroring a server record into component
    state. Give local edits and previews an intentional lifetime.
-   For slow views, compare a cold visit with a warm one. Check embedded REST data,
    resolved selectors and
    [DataCore hydration](../../../resources/packages/nav/src/store/resolvers.ts)
    before counting requests. Identify what each wait protects and when the player
    can first interact. Use network initiators or a focused test for disputed
    timing.
-   For example, [Timeline](../../../resources/packages/bridge/src/routes/game.tsx)
    resolves star nodes before user edges because star synchronization can reset the
    graph. Starting both together can lose waypoint labels. The
    [deep-link test](../../../resources/packages/bridge/src/routes/game.test.tsx)
    covers cached actions with cold navigation. Look for independent reads
    elsewhere.

## Follow changes back to the screen

-   Check the actual thunk contract. For example,
    [patchShip](../../../resources/packages/ships/src/store/actions.ts) returns a
    failure, while
    [useStopAction](../../../resources/packages/shell/src/ship-actions/use-stop-action.ts)
    handles a rejected promise. Trace a successful write and a failed one through
    all affected views. For a refit, compare installed components and cargo after a
    refresh. Preserve a still-valid preview.
-   Follow
    [live delivery and replay](../../../resources/packages/live/src/store/actions.test.ts)
    into the owning stores. Check whether a delayed response or duplicate event can
    rewind newer state, skip a cursor or apply an award twice. Distinguish shared
    stars from private routes and waypoints when checking cache reuse. A
    [countdown](../../../resources/packages/shell/src/ship-actions/use-action-timing.test.ts)
    reaching zero does not complete a server action.
-   Check TypeScript types against the actual REST resource or event. Narrow
    untrusted input at the boundary. Distinguish loading, empty, partial, rejected
    and terminal outcomes where they affect player choices.
-   Follow [HelmError](../../../resources/packages/errors/src/helm-error.ts) through
    display and [telemetry](../../../docs/dev/telemetry.md). Its `message` is the
    code. Use `formatError` for safe detail, preserve `cause` and use
    `HelmError.asyncFrom` for a raw response. Check pending state clears on failure.
    Look for existing reporting before adding another log. Avoid exposing secrets or
    replaying a write with an unknown outcome.

## Check presentation and runtime boundaries

-   Look in `@helm/ui` for reusable controls, readouts and indicators. New shared
    visual primitives belong there with representative stories. Use `@helm/shell`
    for connected compositions and `@helm/bridge` for routes and screen wiring. Keep
    renderer-specific work in `@helm/ship-view` or `@helm/astrometric`. Check
    keyboard access, focus, readable units and feedback beyond color.
-   When imports change, follow package exports through
    [webpack](../../../webpack.config.js) and
    [WordPress asset registration](../../../src/Helm/Admin/Provider.php). Check that
    the [public map](../../../resources/packages/astrometric/src/public-map.ts)
    still works without the Bridge or a player session. Inspect cleanup of
    subscriptions, animation frames and graphics resources when views unmount.
-   Use a store or component test for state transitions, a story for visual
    variants, and a browser trace for navigation, workers or rendering. See
    [helm-test](../helm-test/SKILL.md) for commands. Separate observed behavior from
    hypotheses and show the smallest change that addresses the evidence.
