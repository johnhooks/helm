---
status: draft
area: exploration
priority: p2
---

# Evaluate paging private system records

Follow-up to [continuous system discovery](../continuous-system-discovery.md#discovery-read-costs).

## Problem

The [star menu](../../resources/packages/shell/src/astrometric-actions/system-scan.tsx)
needs survey completion. A [recovery draft](../../resources/packages/shell/src/ship-actions/draft-exploration-card.tsx)
needs one target and its quote. Both request the same full history as the
[records dialog](../../resources/packages/bridge/src/components/system-discoveries.tsx).
[Visible reserve refresh](../../resources/packages/shell/src/hooks/use-system-exploration.ts)
can repeat that work every minute. Paging the observations alone could
hide the selected find while still reading every reserve and known system.

## Proposed investigation

Compare the current response after [SCAN-24](scan-24-limit-survey-reads-to-structural-keys.md)
with smaller reads for menu state, a known target and visible reserves.
Use [SCAN-23](scan-23-look-up-recovery-targets-by-key.md) for the target.
Measure whether browsing old deposits and wrecks also needs paging.
Keep this a research task. Record a recommendation before changing the API.

If paging helps, prototype the [ship action cursor pattern](../../src/Helm/ShipLink/WpdbActionRepository.php)
with a bounded page and one extra row to indicate more results. Compare
with [offset paging](https://mariadb.com/docs/server/ha-and-performance/optimization-and-tuning/query-optimizations/pagination-optimization).
Decide how to order delayed discoveries with tied timestamps. Keep private
row IDs and world generation sequences out of public responses. Scope every
read to the authorized pilot and system, including subsequent pages.

## Acceptance criteria

-   Compare small and 10,000-find histories. Record rows examined, JSON
    decoded, response bytes and requests for opening a menu, reviewing a
    draft, opening records, refreshing and reaching older finds. Include
    reserves and the known-system list. Document fixtures and query plans.
-   Demonstrate how the full structural diagram, an older Timeline scan's
    highlights and a recovery target outside the first page remain usable.
    Keep remote recovery disabled. Compare current reserves with historical
    quantities and distinguish unknown from zero after a failed refresh.
-   Check new discoveries between pages, tied timestamps, changing ships
    or accounts, a delayed reply and simultaneous requests for different
    pages. Describe how to avoid missing, duplicating or leaking records.
-   Describe the REST, `helm/system-discoveries` and Bridge contracts.
    Preserve the meaning of a complete response for existing callers.
    Recommend the smallest change justified by the measurements, including
    keeping the full dialog if it performs acceptably.
