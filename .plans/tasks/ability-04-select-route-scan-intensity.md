---
status: done
area: navigation
priority: p1
depends_on:
    - ability-03-preview-route-scan-costs
---

# Choose route scan intensity

## Problem

The Bridge can trade scan speed for power. An ability caller cannot submit the
intensity used to evaluate that trade.

## Proposed solution

Extend `helm/scan-route` with the optional `intensity` accepted by the route scan
validator. Pass the choice through the normal action factory and keep existing calls
valid. Revalidate the ship and target at submission.

## Acceptance criteria

-   Omission behaves like explicit `normal`. The values `economy`, `normal` and
    `fast` start with the corresponding quoted work rate and power draw under
    identical conditions.
-   Unknown inputs and a ship that became busy since preview cannot start a second
    action or spend power.
-   The submitted choice is verifiable through action history. No forecast token is
    required.
-   Meet the
    [registration and verification requirements](../player-abilities.md#registration-and-verification).

## Verification

36 focused WordPress tests passed with 359 assertions. PHPStan and PHPCS passed.
Authenticated submissions matched the preview at 3, 12 and 48 MJ/hour. Omission
matched normal. Advancing the local resolver through battery loss preserved 3.57
work for a retry. Stopping the retry cleared it.
