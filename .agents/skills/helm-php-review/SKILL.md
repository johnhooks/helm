---
name: helm-php-review
description: >-
    Review Helm WordPress plugin PHP changes, including REST, abilities, hooks,
    services, persistence, ship actions and tests. Use for PHP code reviews,
    convention checks and self-review before handing off PHP changes.
---

# Review Helm PHP

Start with one changed operation. Follow the real caller through permission checks,
the service that owns the rule, and the writes, result or events a player can
observe. Read the nearby tests. Use the sections relevant to that path. Follow the
[project review guidance](../../../AGENTS.md#code-review).

## WordPress entry points and services

-   Look for one owner of each rule. For example, compare
    [REST submission](../../../src/Helm/Rest/ShipActionsController.php) with
    [ability submission](../../../src/Helm/Abilities/Support/ActionSubmission.php).
    Both use `ActionFactory::create()` and `ActionResource`. A validation rule
    implemented only in the controller would leave the ability able to bypass it. A
    preview should leave the action slot, inventory and power untouched.
-   Preserve
    [WordPress REST links and embedding](https://developer.wordpress.org/rest-api/using-the-rest-api/linking-and-embedding/)
    when sharing code with abilities. Reads and writes returning the same resource
    should use the same REST response builder. Check `self`, related links,
    embeddable relations and collection pagination where applicable. Exercise
    `rest_get_server()->response_to_data()` with the requested embeds. Comparing
    `get_data()` alone misses links. Abilities and broadcasts can use the shared
    resource fields without REST metadata.
-   Check who may act on the **exact record used**. Follow route, query and body IDs
    through [ShipPermissions](../../../src/Helm/Rest/ShipPermissions.php) and
    [ShipAccess](../../../src/Helm/ShipLink/ShipAccess.php). Ship ownership applies
    to administrators too. A nonce alone does not establish permission. Check
    validation of external values and escaping where WordPress renders them.
-   Follow [DI52 bindings](../../../docs/dev/dependency-injection.md) through
    `Provider::register()` and hook wiring through `boot()`. Prefer lazy
    `$this->container->callback()` for a straight delegation. Check hook timing,
    argument count and filter return values. A provider can coordinate a hook that
    needs several services.
-   Prefer typed constructor dependencies. Use the existing repository contract when
    a caller needs storage, especially where
    [simulation](../../../src/Helm/Simulation/Provider.php) substitutes memory for
    WordPress. Keep SQL in the persistence layer. Check
    [current bindings](../../../src/Helm/Database/Provider.php) before recommending
    injection of WordPress globals. Repositories currently use `global $wpdb` to
    share WordPress's connection with transaction helpers.
-   Follow Composer's PHP target and PSR-4 layout. Use strict types, native
    signatures, enums for closed choices and PHPDoc for shapes and generics. Keep
    structured inputs typed as they cross services. Let the configured
    [PHPCS rules](../../../phpcs.xml.dist) settle mechanical style questions.

## State and time

-   For [ship actions](../../../docs/dev/ship-actions.md), distinguish the game
    deadline, the worker lease and the technical retry time. Trace a late
    checkpoint. Verify the stored outcome, ship slot, power and awards agree. A
    result can describe work in progress. Status determines finality.
-   Apply the [lock order](../../../docs/dev/database-locking.md) to the actual
    reads and writes. Submission locks the ship to create a new action. Resolving an
    existing action verifies its claim under lock before locking the ship. Check
    affected rows, rollback, cache visibility and what another worker can see. A
    failed database read must not become an empty hold or a missing route.
-   Check that changes and their
    [broadcast records](../../../docs/dev/broadcasting.md) commit together.
    Recording an event inside the transaction is intentional. External delivery must
    only expose committed state. Check private fields against the public resource
    and the intended audience.

## Failures and evidence

Trace a rejected command separately from a failed write. Follow the
[error contract](../../../docs/dev/errors.md) from `ErrorCode` and `HelmException`
to `WP_Error` and the client. Verify the actual HTTP status at the boundary.
`toWpError()` alone does not set it. For client-facing codes, check the
[TypeScript mapping](../../../resources/packages/errors/src/server-error-code.ts).
Check translated player copy, the original exception and structured log context.
Keep internal causes private.

For a permission change, exercise the endpoint with conflicting IDs or another
owner. For a persistence change, inspect saved state after success and failure using
WordPress tests. Use the simulator for deterministic game-time scenarios. A memory
test alone cannot establish SQL lock behavior. See
[helm-test](../helm-test/SKILL.md) for commands. Report a concrete trigger and
effect for each finding, including architectural concerns.
