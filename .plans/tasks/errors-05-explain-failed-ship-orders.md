---
status: done
area: ui
priority: p2
---

# Explain failed forecasts and ship orders

## Problem

The
[route scan preview](../../resources/packages/shell/src/ship-actions/scan/use-scan-preview.ts)
copies a rejected value's `message` into the draft. A native exception can expose
technical text. A `HelmError` shows its machine code. The fallback is untranslated.

For a rejected jump, the store keeps the server's power requirement and recharge
advice.
[Draft action controls](../../resources/packages/shell/src/ship-actions/draft-action-controls.tsx)
pass only the generic wrapper to
[LogCard](../../resources/packages/ui/src/components/log-card/log-card.tsx). The
pilot cannot tell what to change before trying again.

After retries run out, [ActionResolver](../../src/Helm/ShipLink/ActionResolver.php)
records “Something went wrong.” The
[client formatter](../../resources/packages/errors/src/format-error.ts) uses “An
unknown error occurred.” Both conflict with the
[player copy guidance](../../docs/dev/errors.md#writing-safe-error-messages).

## Proposed solution

Normalize forecast failures and format only safe details and causes. Show the
specific rejection beside the affected draft, preserving existing exploration
handling for survey conflicts and invalid targets. Keep the code available for
diagnosis. Use translated fallback copy that identifies the affected system and
consequence. Preserve historical results and worker retry behavior.

## Acceptance criteria

-   Check a safe REST forecast rejection, a native exception, an aborted request and
    a late reply for an old target. Keep retry available on failure and hide
    technical detail. A stale failure cannot replace a newer forecast.
-   Reject a jump for insufficient power. Verify the pilot sees the required and
    available charge and recharge advice when supplied. Preserve the draft. Do not
    display unsafe nested causes or duplicate the same explanation.
-   Check a failed scan draft, an exploration conflict, an exhausted order and an
    unsafe client fallback. Cover the card in Storybook and the connected Bridge
    view. Update the queue and formatter assertions for the revised copy.

## Verification

WordPress passed 65 tests (666 assertions) covering queue and action behavior. All
146 focused client tests passed, including connected Ship Log drafts with mocked
REST failures, retries, cancellation of stale forecasts, exploration conflicts and
safe copy. TypeScript and ESLint passed. Built Storybook and verified the connected
jump card and Cancel in Chromium at 360 and 480 pixels.
