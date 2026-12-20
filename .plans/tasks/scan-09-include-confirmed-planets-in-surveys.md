---
status: draft
area: exploration
priority: p2
---

# Include confirmed catalog planets in system surveys

## Problem

The system generator reads confirmed_planets from the generic star properties. The
catalog loader puts those records in Star::confirmedPlanets. The branch review found
365 omitted planets across 215 non-Sol hosts. A pilot can fully chart Proxima
Centauri without discovering Proxima Cen b.

## Proposed solution

Generate survey candidates from the typed catalog records. Exercise a non-Sol survey
end to end and verify that Proxima Cen b is discoverable, counts toward structural
coverage, and is required for a fully charted system.
