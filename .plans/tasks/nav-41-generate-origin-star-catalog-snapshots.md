---
status: done
area: navigation
priority: p2
depends_on:
    - nav-40-define-star-catalog-wire-format
---

# Generate Origin star catalog snapshots

## Problem

Each cold sync makes WordPress rebuild pages of mostly identical data.
Exporting the full nodes response would also put waypoints and potentially
restricted information into a file shared between players.

## Proposed solution

Build a deterministic snapshot from the Origin's shareable system nodes
and published stars. Preserve node IDs and distinguish star coordinates
from system coordinates. Exclude hidden content, waypoints, routes, ship
state and player information. Compare the export with the allowed subset
of the existing REST responses.

Give operators a repeatable WP-CLI build and validation command. Verify
that repeated builds on unchanged data produce identical bytes, and that
a failed or inconsistent read cannot publish a partial sky. Test the PHP
encoder against the shared fixture and a seeded multi-star system.

## Verification

`wp helm export catalog <file>` produced identical bytes on repeat runs.
`--check` verified the result against a fresh read. The full seeded sky
matched all eight REST pages. The [WordPress tests](../../tests/Wpunit/Stars/CatalogExportTest.php)
cover a binary system, restricted companions, empty systems, waypoints,
stale files, broken metadata and links, active generation and SQL failure.
See the [operator guide](../../docs/dev/star-catalog.md#export-an-origin).
