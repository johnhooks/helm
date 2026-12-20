---
status: draft
area: dev
priority: p2
---

# Keep server error codes in sync

## Problem

At `4910d51`, [ErrorCode](../../src/Helm/Core/ErrorCode.php) defines 57 cases and
[ServerErrorCode](../../resources/packages/errors/src/server-error-code.ts)
mirrors 49. The client can receive all the strings but lacks typed names for eight
cases. The current [tests](../../resources/packages/errors/src/error.test.ts) sample
a few values, so missing cases pass unnoticed.

| Domain     | Missing PHP cases                                |
| ---------- | ------------------------------------------------ |
| Simulation | `SimulationInvalidConfiguration`                 |
| Input      | `InputShipIdRequired`, `InputActionIdRequired`   |
| System     | `SystemNotFound`                                 |
| Action     | `ActionCancellationUnsupported`                  |
| Navigation | `NavigationSearchLimit`, `NavigationScanStopped` |
| Ship       | `ShipInsufficientPower`                          |

## Proposed solution

Mirror the missing codes and check the complete mapping against PHP. Keep the
client's own [ErrorCode](../../resources/packages/errors/src/error-code.ts)
separate. Preserve existing wire values and HTTP mappings.

## Acceptance criteria

-   Compare every PHP case name and its full `helm.` code with the TypeScript server
    enum. Include `ClockUnavailable`, already present on both sides.
-   A missing, extra or mismatched entry fails the check and identifies the
    difference. A count alone cannot catch two swapped values.
-   Confirm a real server code such as `helm.ship.insufficient_power` can be matched
    without inspecting translated text. Continue to accept WordPress core errors
    outside the Helm enum.
