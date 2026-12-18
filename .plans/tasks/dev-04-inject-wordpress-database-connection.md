---
status: draft
area: dev
priority: p2
---

# Inject the WordPress database connection

## Problem

Helm repositories and transaction helpers read `global $wpdb` inside their
methods. This hides which services need a connection and forces concurrency
tests to swap the global when simulating two workers. If a repository writes through a different
connection, rolling back the transaction leaves those writes in place.

## Proposed solution

Bind `\wpdb::class` lazily in the [database provider](../../src/Helm/Database/Provider.php)
to the existing WordPress connection. Use constructor injection in repositories
and transaction services. Keep the global lookup at the binding and preserve
the existing repository contracts and in-memory simulation.

Verify that a worker's queries, locks, savepoints and rollbacks all use the
same connection. Exercise competing workers with independently injected
connections and confirm that one worker cannot release the other's claim.
Replace global swaps in affected tests and update the
[dependency injection guide](../../docs/dev/dependency-injection.md#wordpress-globals)
to explain why the explicit binding is required.
