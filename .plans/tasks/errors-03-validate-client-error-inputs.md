---
status: done
area: dev
priority: p1
---

# Validate client error inputs before display

## Problem

The [REST error guard](../../resources/packages/errors/src/utils.ts) accepts any
object with string `code` and `message` fields. A native `Error` carrying
`code: 'EIO'` passes this check.
[HelmError.from](../../resources/packages/errors/src/helm-error.ts) then marks its
diagnostic message safe and loses the original exception.

The same guard leaves `additional_errors` unchecked. An object in place of the array
or a null entry makes normalization throw. In
[createAction](../../resources/packages/actions/src/store/actions.ts) this prevents
`CREATE_ACTION_FAILED` from reaching the reducer. The draft stays in the submitting
state. A malformed child can also supply a non-string display value.

## Proposed solution

Keep native exceptions unsafe and preserve them as causes. Validate the REST
envelope and nested entries before using them. Preserve legitimate WordPress error
codes, translated detail, status and valid causes. A malformed response must still
produce a usable failure through the [existing API](../../docs/dev/errors.md).

## Acceptance criteria

-   Verify `from`, `asyncFrom` and `formatError` with a coded native exception,
    valid REST JSON, a raw response and malformed nested entries. No native
    diagnostic reaches the player, including through a wrapped cause.
-   Cover `additional_errors` containing an object instead of an array, `[null]` and
    a child with a non-string message. No conversion or rendering step throws.
-   Reject a submission with malformed data. Check the real store clears
    `isSubmitting`, keeps the draft and reports a safe failure. Assert a single
    request. Keep valid persisted action errors readable.

## Verification

All 181 action and error tests passed, including coded exceptions, malformed REST
responses, persisted errors and a single failed submission through the registered
store. ESLint and TypeScript passed.
