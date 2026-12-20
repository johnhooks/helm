# Helm Design System

LCARS-inspired UI kit for ship operations. Compact, glanceable, WordPress-native.

## Intent

-   **Dark mode only** - no light mode; space is dark
-   **Compact, glanceable layouts** that fit within WP widgets without losing
    hierarchy
-   **Less color-dependent** structure: color supports meaning but never carries it
    alone
-   **Operational clarity** over ornamentation; elegance comes from restraint and
    rhythm
-   **Accessible**: WCAG AA contrast, focus rings, reduced motion support

## Principles

1. **Glanceable Status** Key state is readable in under one second at widget scale.

2. **Quiet by Default** The interface stays calm until attention is required.
   Components default to neutral tones — color is applied intentionally, not
   automatically.

3. **Redundant Signals** Every critical state is expressed via text + shape +
   position, with color as a helper.

4. **Compact Rhythm** Everything aligns to a small, predictable grid so dense
   layouts remain orderly.

5. **Crew Flow** Components favor quick scanning and minimal interaction overhead.

## Visual Language

### Typography

-   Antonio as the primary typeface (condensed, LCARS-inspired)
-   Labels uppercase for scannability
-   Mixed case for longer status text
-   Use 12px or larger for explanatory text and ordinary controls.
-   Compact labels, units and secondary instrument annotations may use 9–11px when
    they remain legible at the intended viewing distance.
-   Make the value that drives the pilot's decision the largest element in a
    readout. For example, give the next check's power cost more weight than its `MJ`
    unit.

### Color Philosophy

Default to **neutral structure**: dark backgrounds with muted text. Reserve strong
color for **intentional emphasis** — an active action, a critical alert, a system
identity. Never require color alone to understand meaning; use labels and shape
markers.

Every component defaults to `tone="neutral"` (warm gray). This keeps the console
calm. When a component needs to pop — an active scan, a shield alert, a navigation
panel — pass an explicit tone. The contrast between neutral defaults and intentional
color is what gives color its power.

### Shape Language

-   **Edge-aligned stacks**: vertical button columns anchored to left or right edge
-   **Square interior edges** where buttons meet the panel edge; outer corners stay
    rounded
-   **Header/footer bars**: horizontal bars with labels at top or bottom
-   **Indicator shapes**: orbs, bars, stacks, matrices for quick status cues
-   Consistent radii across components for visual coherence

## Tokens

Design tokens use the `--helm-ui-*` namespace, defined in `tokens.css` on
`.helm-page-root`.

### Base Surfaces

```css
--helm-ui-color-bg: #0a0a0a;
--helm-ui-color-surface: #141414;
--helm-ui-color-surface-2: #1b1b1b;
--helm-ui-color-border: #2a2a2a;
```

### Text

```css
--helm-ui-color-text: #f0e6d2;
--helm-ui-color-muted: #a39a88;
```

### Semantic

```css
--helm-ui-color-accent: #f2b654;
--helm-ui-color-danger: #cc4444;
--helm-ui-color-danger-accent: #ff6b6b;
--helm-ui-color-warning: #e8953a;
--helm-ui-color-success: #8fbf4d;
--helm-ui-color-info: #7fb2ff;
```

### LCARS Palette

Extended palette for varied status displays and visual interest:

```css
--helm-ui-color-orange: #ff9900;
--helm-ui-color-gold: #ffcc66;
--helm-ui-color-blue: #99ccff;
--helm-ui-color-sky: #6699cc;
--helm-ui-color-ice: #ccddff;
--helm-ui-color-lilac: #cc99cc;
--helm-ui-color-violet: #9999cc;
--helm-ui-color-coral: #ee987b;
--helm-ui-color-teal: #7bd1c7;
```

### Contrast Foregrounds

Hand-picked dark foreground colors for text on tone-colored backgrounds. Grouped by
color temperature:

```css
--helm-ui-fg-on-warm: #1a1206; /* accent, warning, orange, gold, neutral */
--helm-ui-fg-on-warm-muted: #3b2a10;
--helm-ui-fg-on-cool: #0f1420; /* info, blue, sky, ice */
--helm-ui-fg-on-cool-muted: #1f2e4a;
--helm-ui-fg-on-purple: #1b0f1e; /* lilac, violet */
--helm-ui-fg-on-purple-muted: #3b2a3f;
--helm-ui-fg-on-green: #0f140a; /* success */
--helm-ui-fg-on-green-muted: #2f3a24;
--helm-ui-fg-on-red: #1a0808; /* danger */
--helm-ui-fg-on-red-muted: #3a1414;
```

### Sizing

```css
--helm-ui-radius-md: 12px;
--helm-ui-radius-lg: 16px;
--helm-ui-stack-gap: 8px;
--helm-ui-font-family: 'Antonio', 'Helvetica Neue', Arial, sans-serif;
```

## Tone System

The tone system is the primary color abstraction. It provides a single `tone` prop
across all components, sourced from one TypeScript type (`LcarsTone` in `tones.ts`)
and one CSS file (`tones.css`).

### How It Works

A tone class (`.helm-tone--{name}`) sets three CSS custom properties:

| Variable               | Purpose                                                            |
| ---------------------- | ------------------------------------------------------------------ |
| `--helm-tone`          | The tone color itself (used for text, borders, fills, focus rings) |
| `--helm-tone-fg`       | Contrasting foreground for text on the tone as a background        |
| `--helm-tone-fg-muted` | Dimmed foreground variant for secondary text on the tone           |

### Available Tones

The available tones are `neutral`, `accent`, `muted`, `danger`, `success`,
`warning`, `info`, `orange`, `gold`, `blue`, `sky`, `ice`, `lilac`, `violet`,
`coral`, and `teal`.

### Neutral by Default

Every component defaults to `tone="neutral"`. This is a deliberate design choice —
the console stays calm and structural until you intentionally apply color. A few
components have domain-specific defaults where a non-neutral tone is part of their
identity:

| Component       | Default   | Reason                  |
| --------------- | --------- | ----------------------- |
| TitleBar        | `gold`    | LCARS structural chrome |
| LcarsFrame      | `gold`    | LCARS structural chrome |
| LcarsModal      | `gold`    | LCARS structural chrome |
| ContextMenu     | `sky`     | Distinct from content   |
| Everything else | `neutral` | Quiet by default        |

Primary buttons inherit tone by default. If a parent sets `helm-tone--{name}`, a
primary button will use it. Passing a `tone` prop on the button overrides the
inherited value.

### Two Layers: Tones and Surfaces

Components use tones in one of two ways:

**Layer 1 — Tone as accent** (display components): The tone color appears as text,
borders, or fills on a dark background. Used by readouts, indicators, badges,
panels, countdowns, progress bars, log cards, and structural chrome.

```css
color: var(--helm-tone);
border-color: var(--helm-tone);
background: var(--helm-tone); /* for fills like progress bars */
```

**Layer 2 — Tone as surface** (interactive components): The tone color IS the
background, with contrasting foreground text. Used by buttons, segmented controls,
and select control selected states. The bridge class `.helm-surface--toned` derives
`--helm-surface-*` variables from `--helm-tone-*` variables:

```css
.helm-surface--toned {
	--helm-surface-bg: var(--helm-tone);
	--helm-surface-fg: var(--helm-tone-fg);
	/* ... hover, border, muted variants derived automatically */
}
```

This means adding a new tone requires only one block in `tones.css` + one entry in
`tones.ts`. Every component gets it for free.

## Building New Components

Start with the components and tokens in `@helm/ui`. When a screen needs a new
interaction or visual treatment, add a variant to an existing component or build a
shared component in the library first. Show the relevant states in Storybook and
test the interaction before composing the screen. Keep game data, rules and
persistence in the caller.

### Game shell headings

Use `TitleBar` with `variant="page"` for a shell view’s single h1. Place the current
status or a compact control in its action area. The default panel variant keeps an
h2. See **Layout / GameShell / Page Heading**.

### Meridian loadout

Use `PioneerView` from `@helm/ship-view` for the interactive Loadout. Pass the
product slug, model, tone and accessible label for each of the five visible systems.
Keep selection and previews in the parent so the model and readouts describe the
same fit. Drawing and Lit share geometry and an orthographic camera. Both open and
reset to a side elevation. Switching styles preserves the orbit, zoom and preview.
Show all system colors in the overview. When a module is selected, keep its system
color and mute the rest of the ship. A dashed underline marks a preview.

The renderer loads on demand, redraws only when the view changes and releases its
WebGL context on exit. Unknown products, unavailable WebGL 2 or context loss leave
the five model buttons usable on their own. Register new product geometry in
`@helm/ship-view` and check every model against the product catalog. Use **Display /
PioneerView** in Storybook to inspect the viewer in isolation. **Bridge / Ship
Loadout / Explorer loadout** lets you try all products and reset each sample fit
independently. The **Meridian** story adds jump playback and an experimental choice
of sublight engines.

Design each assembly as a replaceable section of the ship. Keep the mounting points
fixed and vary the mass, outline and visible working surfaces between products.
Compare fits at the same camera angle. The open frame should still explain how
adjacent modules connect.

Meridian uses the Keel layout. The small bridge hangs below two rails. The sensor
package forms the middle of the bow and the navigation computer forms its roof. With
both parts removed, the fixed structure should be open.

The loadout uses coral for drive, gold for core, teal for shields, blue for
navigation and lilac for sensors. Pass the same tone to the socket,
`SegmentedControl` list, `Readout` and `CapacityBar` segment. The list keeps the
fitted and preview states separate. A ruled readout compares the new value with
`previousValue` at the displayed precision. The bar measures allocated space against
total capacity.

### Ship systems

`SystemGauge` pairs a socket glyph and tone with a named percentage. Label the
actual measurement beside the gauge, such as core life or sensor accuracy. Omit the
level when the reading is unavailable. Zero means the measured value is empty. Use
`StackIndicator` beside power-dependent readouts to compare the current value with
the same equipment in Overdrive.

### Display Component (tone as accent)

For components where the tone colors text, borders, or small fills on a dark
background:

```tsx
import type { LcarsTone } from '../../tones';

interface MyComponentProps {
	tone?: LcarsTone;
}

export function MyComponent({ tone = 'neutral' }: MyComponentProps) {
	const classNames = ['helm-my-component', `helm-tone--${tone}`].join(' ');

	return <div className={classNames}>...</div>;
}
```

In CSS, reference `var(--helm-tone)` for the accent color:

```css
.helm-my-component__label {
	color: var(--helm-tone);
}
.helm-my-component__border {
	border-color: var(--helm-tone);
}
```

### Interactive Component (tone as background)

For components where the tone is a solid background with contrasting text (buttons,
selected states):

```tsx
const classNames = [
	'helm-my-control',
	`helm-tone--${tone}`,
	'helm-surface--toned',
].join(' ');
```

In CSS, reference `--helm-surface-*` variables:

```css
.helm-my-control {
	background: var(--helm-surface-bg);
	color: var(--helm-surface-fg);
}
.helm-my-control:hover {
	background: var(--helm-surface-bg-hover);
}
```

### Focus Rings

Components with a tone prop use `var(--helm-tone)` so the focus ring matches the
component's color. Structural layout components without a tone prop (e.g.,
SideDrawer) use `var(--helm-ui-color-accent)` as a fixed accent.

```css
/* Toned component */
.helm-my-component:focus-visible {
	outline: 2px solid var(--helm-tone);
	outline-offset: 2px;
}

/* Structural component (no tone prop) */
.helm-layout__toggle:focus-visible {
	outline: 2px solid var(--helm-ui-color-accent);
	outline-offset: 2px;
}
```

### Animations

All animations must respect `prefers-reduced-motion`:

```css
.helm-my-component--active .helm-my-component__element {
	animation: my-pulse 2s ease-in-out infinite;
}

@media (prefers-reduced-motion: reduce) {
	.helm-my-component--active .helm-my-component__element {
		animation: none;
	}
}
```

### Checklist

When adding a new component:

1. Accept `tone?: LcarsTone` with a default of `"neutral"`
2. Apply `helm-tone--${tone}` to set `--helm-tone` CSS variables
3. Use `var(--helm-tone)` for accent colors (display) or `helm-surface--toned` for
   backgrounds (interactive)
4. Use `var(--helm-tone)` for focus rings
5. Add `prefers-reduced-motion: reduce` for any animations
6. Add a `Tones` story showing the component across several tone values
7. Export the component and any types from `index.ts`

## Component Concepts

### Widget

A composition pattern (Panel + ButtonPanel + TitleBar), not a standalone component.
Combines a content area with optional edge button panel and title bar. Title bars
can appear at top or bottom, aligned opposite to the button edge for visual balance.

### Button Panel

Vertical stack of buttons anchored to widget edge. Buttons in panels have squared
interior edges where they meet the panel, creating a unified control surface.

### Title Bar

Horizontal bar with label. Acts as section header or footer. Squared on the edge
that joins with a button panel, rounded on the free end.

### Button

LCARS-style button supporting stacked layouts. Can display primary label plus
secondary code (e.g., "SCAN" + "S-01"). Edge variants for panel integration. API:
`variant` (structure: primary, secondary, tertiary, ghost, danger) + `tone` (color).
The `tone` prop only affects the `primary` variant — other variants use their
structural surface colors.

### Indicators

Visual status cues designed for quick scanning:

| Indicator  | Use Case                               |
| ---------- | -------------------------------------- |
| **Orb**    | Simple on/off or status state          |
| **Bar**    | Horizontal level (shields, power)      |
| **Stack**  | Vertical segmented gauge (tank levels) |
| **Matrix** | Grid of cells for multi-state displays |
| **Arc**    | Angular/radial values                  |
| **Warp**   | Special animated warp status           |

All indicators support the full tone palette for consistent coloring.

## Layout Patterns

### Edge Button Widget

Primary pattern for system controls:

-   Button panel on left or right edge
-   Title bar opposite the buttons
-   Content fills remaining space
-   4-6 buttons maximum per panel

### Status Grid

2x2 or 2x3 grid of readouts:

-   Consistent indicator width for alignment
-   Short labels, abbreviated units
-   Values prominent, labels secondary

### Compact Density

-   Limit to 4-6 items per widget
-   Prefer short status lines over paragraphs
-   Use indicators for trends, text for values

## Accessibility

-   Check [type sizes and hierarchy](#typography) in context at the intended viewing
    distance, including on narrow screens.
-   WCAG AA contrast for all text
-   Focus rings visible and tone-aware (match component color)
-   Respects `prefers-reduced-motion` — all animations disabled
-   All interactive elements keyboard accessible

## Storybook organization

**Design Explorations** groups proposed screen compositions and illustrative action
lifecycles. Stories for shipped components stay under their component categories, so
exploratory examples do not imply that they render the live action cards or read
production state. **Ship Actions / Jump** and **Ship Actions / Scan** render the
real action wrappers against isolated `@wordpress/data` stores seeded with scenario
state. Their resolvers are omitted, so the stories do not fetch from WordPress or
Datacore.

## Future Considerations

UI library additions under consideration:

-   **Alert**: Dismissible/persistent notifications
-   **Elbow**: LCARS corner connector (adds complexity, deferred)
-   **Data Table**: Dense list for contacts/logs

### Route itinerary

The horizontal `Route` and `RouteStepIndicator` remain available for compact
overviews and wider layouts. Use the vertical itinerary when a narrow card needs
readable stop labels and per-leg details.

`RouteItinerary` is the presentational vertical route display exported by
`@helm/ui`. The **Design Explorations / Ship Actions / Jump** and **Design
Explorations / Ship Actions / Scan** stories demonstrate jump planning, active
travel, scan discoveries, narrow layouts, and paired tones.

The caller supplies `nodes`, each with an explicit `state`, optional `current`
marker, celestial glyph information, and display text. Each node may have an
`outgoingLeg` with its own state and description. A completed node can therefore
have an active outgoing leg. Omit the leg to render no connector; a last node may
have an open-ended outgoing leg for an ongoing scan. An optional `target` is
rendered separately from the known path, without becoming a step or implying a
connection.

The component does not read ship/action stores, calculate time or percentages, infer
progress, or manage expansion. Action-specific adapters own those decisions and pass
presentation props down. Drafts show the itinerary. Active and completed flight
entries keep it in the expandable details so the destination and outcome stay
visible.

`tone` provides action identity and `activityTone` provides its activity accent. The
current examples use sky/gold for navigation and lilac/orange for scanning, all from
the existing palette. Defaults are neutral, with activity inheriting the base tone.
Stars retain their spectral glyphs and waypoints retain diamonds. Completed segments
use subdued solid connectors; upcoming segments are quiet; active connectors sweep
in the activity tone; failed segments use danger styling. Current-step semantics are
explicitly controlled by `current`, independently of animation. State text is
available to assistive technology. Motion respects `prefers-reduced-motion` and can
also be disabled with `animate={false}`.

### Compact dialogs

Use `LcarsModal` with `variant="compact"` for system records and route scan
confirmation. The WordPress modal handles focus, Escape and outside clicks. Both the
map toolbar and the star context menu use **System · AU** to open system records.
Only the ship’s current system offers scan drafts.

### Flight log

Use **Ship Actions / Flight log** to try the live renderers with a local WordPress
registry. **Layout / Flight Log** shows the shared components in isolation.
`FlightEntry` owns the instrument, elapsed time, energy, outcome, alerts and
disclosure. `FlightReadings` arranges standard `Readout` components with the label
above the value, just as in drafts. Use medium for the active action and small for
history and expanded details. Pass measurement units, including percent signs,
through `unit` so the value stays numeric and the unit is muted. Keep duration and
energy spent together on the compact icon line beside the outcome. `FlightSummary`
is the compact version used inside the map link and completion notice. Keep router
links, store subscriptions and decisions about which readings to show in Bridge and
Shell.

The current decision gets the most space. Drafts retain their forecast, Confirm and
Cancel. Now shows the next event and keeps Stop available for route scans,
exploration and recovery. **Stop scan** asks for confirmation with the destination
and current leg work, then waits for the server response. **Keep scanning**, Escape
and outside clicks dismiss without stopping. A stopped route keeps discoveries and
spent power. Retrying starts with zero accumulated work. Jump cancellation remains
deferred. A countdown reaching zero pauses the instrument until a server update
arrives. Keep the route scan timer at `0:00` and its cost and projected power
visible during that wait. One history entry represents one attempt. A checkpoint
updates that entry.

| Action        | What the pilot needs to know                                                                                                                                                                                                                                           |
| ------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Route scan    | Compare the next check’s chance and cost with projected power. The inner arc times the check and the outer arc tracks the longer sweep. On a power stop, show the leg’s work percentage separately from chance. Expand for raw work, missed sweeps and the known path. |
| Jump          | Show the current leg as a line between two named markers. Keep the full route in Details. Use readouts for core life and wear from recorded phases.                                                                                                                    |
| System survey | Distinguish new bodies this run from total system coverage. Open system records with the action ID to highlight these discoveries.                                                                                                                                     |
| System scan   | Pair deposit and wreck counts with Prospecting and Wreck hunting speed, draw and estimated endurance while active. Expand for discovery times and original observations.                                                                                               |
| Mining        | Show recovered units, resource and observed units left. Cargo capacity and power can both stop recovery.                                                                                                                                                               |
| Salvage       | Keep acquired gear visible on a partial result or failure. Expand for module names.                                                                                                                                                                                    |

Open records at the scanned system even after travel. Highlight only the finds from
the selected action. Keep remote recovery disabled. In records, show the latest
recorded quantity and observation time. If the quantity has changed, show the
original reading alongside it. Distinguish an unknown quantity from confirmed
exhaustion.

Group history by local end date. Measure duration from creation to the recorded
checkpoint when it falls within the action interval, otherwise to the final update.
An update timestamp can include server delay. Keep zero distinct from a missing
reading. A power forecast uses the confirmed mode and recharge rate. Recovery
prepays each cycle, so a warning concerns funding another cycle. Show the hourly
draw for continuous surveys.

**Design Explorations / Timeline** compares illustrative layouts. The last paid
chance, peak chance, per-check trace, energy spent jumping and exact work inherited
at retry would help compare attempts. These require additional history. Keep those
readings in simulated examples until the server supplies them. See
[the route scan investigation](../.plans/tasks/nav-38-investigate-route-scan-work-carryover.md).

## Abbreviations and units

Use the [LCARS abbreviation reference](ui/abbreviations.md) for compact labels, unit
spellings, and numeric readout formatting.
