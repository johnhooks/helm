# Speed up the first usable star map

In progress. During ship action scheduling checks at `93315b2`,
one fresh Bridge session timed out before a node request appeared. Other
runs fetched eight pages of the same sky. Track startup and transfer
separately. The goal is to let a pilot select a star and inspect the active
route sooner, including on the first visit.

## Scope

The [browser comparison](../docs/ideas/binary-star-catalog.md#bridge-comparison)
cut median cold time to select a star from 5.00 s to 2.73 s on a throttled
connection using prebuilt compact JSON. Binary took 2.71 s and saved about
8 KB compressed. Use [compact JSON v1](../docs/dev/star-catalog.md) on
a cache miss. Keep binary as a benchmark for larger catalogs.

Each Origin supplies its shared systems and stars. Datacore retains
waypoints and player connections separately. Replace the full snapshot
when a catalog changes. Leave gameplay, the scheduler, the public theme
map and the existing REST contracts alone.

## Progress

The Bridge loads [compact JSON](../docs/dev/star-catalog.md) and checks
each pilot's discoveries independently. On a throttled connection, cold
selection fell from 5.07 s to 2.97 s. Warm visits reused the entire sky.
[Nav-46](tasks/nav-46-verify-star-catalog-loading-and-recovery.md) tracks
the remaining performance and recovery checks. [Issue 02](tasks/issue-02-catalog-without-persistent-object-cache.md)
covers sites without a persistent object cache.

## Known tradeoffs

-   **Positional rows.** The decoder depends on column order, types,
    units and null meanings. Swapping two numeric fields can silently
    produce valid but incorrect data. Change the format version for any
    incompatible change. Update the [wire contract](../docs/dev/star-catalog.md#file-and-manifest)
    and [shared fixtures](../tests/_data/fixtures/star-catalog/) alongside
    the PHP encoder and TypeScript decoder. Test rejection of unsupported versions.
-   **Whole catalog updates.** Editing one star invalidates the server
    manifest. If the resulting bytes change, each browser downloads and
    replaces the entire shared sky on its next visit. The seeded catalog
    is 371,171 bytes. Measure edit frequency and replacement costs on
    larger skies in [nav-46](tasks/nav-46-verify-star-catalog-loading-and-recovery.md)
    before considering partial updates. Pilot routes survive replacement.
-   **Persistent object cache.** Sites using WordPress's default request
    cache still load system pages over REST on a cold visit. Local
    browser reuse still works. [Issue 02](tasks/issue-02-catalog-without-persistent-object-cache.md)
    tracks whether another server storage option is worth maintaining.

## Known issue

[Issue 03](tasks/issue-03-preserve-catalog-when-opening-settings.md)
tracks Settings replacing a valid Bridge catalog with paged REST data
even when persistent caching is available.

## Delivery sequence

1. [Measure cold startup and compare loading strategies](tasks/nav-39-investigate-progressive-star-map-loading.md).
2. [Define the wire format and fixtures](tasks/nav-40-define-star-catalog-wire-format.md).
3. [Generate a deterministic snapshot per Origin](tasks/nav-41-generate-origin-star-catalog-snapshots.md).
4. [Publish versions and handle catalog changes](tasks/nav-42-publish-versioned-star-catalog-manifests.md).
5. [Decode and validate the file](tasks/nav-43-decode-and-validate-star-catalogs.md).
6. [Separate shared systems from player routes](tasks/nav-44-separate-catalog-and-route-sync.md).
7. [Integrate version checks, reuse and REST fallback](tasks/nav-45-load-versioned-catalog-in-bridge.md).
8. [Verify performance and recovery](tasks/nav-46-verify-star-catalog-loading-and-recovery.md).

After the format is agreed, the exporter, decoder and Datacore changes
can proceed independently. Integrate them only once their fixtures agree.

## Completion criteria

-   Record comparable cold and warm runs with a working selection and
    visible active route. Explain time spent before the first request.
-   Show a repeatable cold-load improvement without slowing warm visits.
    An unchanged snapshot needs no new catalog transfer.
-   Adding a star updates the sky without resetting a pilot's discoveries.
    New waypoints and ship movement never require a catalog rebuild.
-   Match the current map, system details and multi-leg routes. Keep
    private data out of shared files and isolated between pilots.
-   Recover from missing or corrupt snapshots and failed imports without
    losing the last usable map. Document how to rebuild and roll back.
