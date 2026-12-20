---
status: done
area: dev
priority: p1
---

# Normalize ship and action log context

## Problem

Callers duplicate identifiers. A buffered log can render a mutable object long after
its values changed.

## Proposed solution

Add logger-level Monolog processors for ShipLink and Action before message
interpolation. Use stable scalar identifiers in ordinary logs. Opt in to bounded,
allowlisted snapshots with HELM_LOG_DIAGNOSTICS independently of HELM_LOG_LEVEL. Use
only values in memory. Verify IDs, placeholders, immutable buffered output,
redaction, mismatched IDs and failures during projection.

Follow the [ship action diagnostics milestone](../ship-action-diagnostics.md) and
the [design proposal](../../docs/ideas/ship-action-diagnostics.md).

## Verification

Eight logging tests passed with 40 assertions, including buffered mutation, query
counts, private fields, compact output and projection failures. PHPCS and PHPStan
passed.
