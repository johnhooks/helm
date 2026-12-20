# Keep ship failures safe and actionable

A pilot who cannot start a jump needs to know whether to recharge, correct the route
or check the ship log before trying again. An operator needs the operation, relevant
IDs and cause. Keep technical details out of player messages.

Completed locally. This milestone addressed eight issues and two partial fixes from
the review at `4910d51`. Four earlier fixes still held. The review used isolated PHP
and TypeScript probes, WordPress error serialization and source inspection. The
checks below describe what each task must demonstrate in the application.

## Delivery order

1. [ERRORS-02](tasks/errors-02-report-failed-action-writes.md) Return a safe failure
   when an order cannot be saved through REST or an ability.
2. [ERRORS-03](tasks/errors-03-validate-client-error-inputs.md) Keep native
   exceptions private. Clear pending submissions even when REST errors are
   malformed.
3. [ERRORS-04](tasks/errors-04-preserve-navigation-error-details.md) Handle node
   query failures, correct route planning statuses and retain structured failures
   when the map loads.
4. [ERRORS-05](tasks/errors-05-explain-failed-ship-orders.md) Show safe scan
   forecast and order rejection reasons. Align server and client fallback wording.
5. [ERRORS-06](tasks/errors-06-align-server-error-codes.md) Restore the eight
   missing TypeScript codes and check parity with PHP.

## Scope

Use the [error contract](../docs/dev/errors.md) and
[failure handling guidance](../AGENTS.md#failure-handling). Preserve the distinction
between a rejected order, a failed write and an unknown outcome. Never replay a
write to discover whether it succeeded. Keep gameplay, worker retry rules and
ownership checks unchanged.

[ERRORS-01](tasks/errors-01-review-helm-error-api.md) covers the separate question
of how to name and expose `HelmError` fields. These fixes can use the existing API.

## Regression checks

Keep these four fixes covered while changing the error paths. The
[database failure survey](database-failure-survey.md) describes the original read
failures.

-   [Ship state](tasks/db-03-stop-on-unreadable-ship-state.md) must never be rebuilt
    from defaults on a failed read. Missing operational state still returns 422 on
    scan previews. A failed query returns 500.
-   [Fitted systems](tasks/db-04-reject-failed-loadout-queries.md) must report a
    failed query on direct and embedded reads. Keep the last good systems in the
    Bridge.
-   [Action history](tasks/db-07-reject-unreadable-action-history-pages.md) must
    preserve the cursor on failure. A successful empty page remains a valid result.
-   [Loadout failures](../src/Helm/Rest/ShipController.php) must retain the ship ID
    and underlying runtime exception in diagnostics while returning safe copy.

## Acceptance

Exercise the same failed order through REST and an ability. Check the response,
saved state and events together. Follow a rejected jump and an unavailable forecast
through the Bridge. The pilot can still act on the draft and sees only safe text.
Verify that diagnostics identify the operation, relevant IDs and cause. Record the
evidence for each task and any limits on what was tested.

## Verification

All five tasks passed on `feat/error-handling`. After review fixes, the full suites
passed with 1,250 WordPress tests (13,612 assertions), 1,431 Vitest tests and 59
Playwright tests. PHPStan, PHPCS, TypeScript, ESLint, Markdown formatting and the
production, Storybook and manual builds passed. Webpack reported bundle size
warnings.

The WordPress tests used a disposable database. They submitted the same jump through
REST and the registered ability and checked rollback and diagnostics. Connected Ship
Log tests used the real action store with mocked REST responses. Chromium checks
covered the rejected jump in Storybook at 360 and 480 pixels. These checks left the
local game database untouched.

-   Scan previews returned 422 for missing state and 500 for a failed read. Neither
    path rebuilt ship state.
-   Direct and embedded fitted system failures remained visible. The Bridge retained
    the last successful systems.
-   A failed history page preserved the retry cursor. An empty first page remained a
    success.
-   A failed loadout exchange logged the ship ID and the original exception. The
    response omitted internal details and the exchange rolled back.
-   REST and abilities preserved the running order and original loadout after failed
    cancellation and refit saves. Jump tests covered failed lock queries, route
    lookups, action inserts, state updates and broadcasts.
-   With the real WordPress request library and a simulated network failure or
    non-JSON response, the Bridge kept the draft and sent one request. Chromium
    displayed the unconfirmed order at 360 and 480 pixels.
