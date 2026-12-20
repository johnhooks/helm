---
status: done
area: dev
priority: p1
---

# Report failed action writes through both entry points

## Problem

[ActionFactory](../../src/Helm/ShipLink/ActionFactory.php) inserts an order and then
saves the ship's current action ID. If the state update returns false, the factory
throws a plain `RuntimeException`. It calls rollback and translates `QueryFailure`
and domain exceptions, but this exception escapes both
[REST](../../src/Helm/Rest/ShipActionsController.php) and
[ability submission](../../src/Helm/Abilities/Support/ActionSubmission.php). Neither
caller receives the expected structured failure. An isolated failed update
reproduced this after the insert through both entry points.

## Proposed solution

Translate known persistence failures in the shared submission path. Preserve the
underlying cause before rollback can clear database diagnostics. Return a safe
action error with its mapped status. Keep normal validation rejections distinct.
Check equivalent failed writes during immediate resolution. Preserve the existing
transaction and event boundaries.

## Acceptance criteria

-   Fail the ship update after a successful insert in a WordPress test. Exercise the
    REST route and a registered write ability. Both return the same stable code and
    HTTP 500 without exposing SQL or exception text.
-   Verify no new order, occupied slot, charge, inventory change or broadcast
    survives rollback. A legitimate unchanged update still succeeds.
-   Capture the operation, ship ID, action ID when available and technical cause in
    the application log. Keep busy and invalid orders on their existing rejection
    paths. Never automatically resubmit an order after an uncertain response.

## Verification

WordPress passed 127 focused tests (615 assertions). The controller suite passed
again after formatting (29 tests, 193 assertions). Both registered entry points
returned the mapped 500 after an insert. Verified rollback, no broadcasts,
diagnostic context and unchanged writes. PHPStan and PHPCS passed.
