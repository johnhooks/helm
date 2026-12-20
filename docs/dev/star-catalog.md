# Bridge star catalog v1

A snapshot holds the shareable **system nodes and stars of one Origin**. WordPress
remains authoritative. The caller of the
[PHP encoder](../../src/Helm/Stars/CatalogSnapshot.php) must supply only shareable
systems and published stars. Never put waypoints, routes, discoveries, ship state or
hidden systems in this file. Publication and Bridge loading are separate steps in
the [milestone](../../.plans/star-catalog.md).

## Bridge bootstrap and object cache

On sites with a persistent WordPress object cache, the Bridge and Settings include
`window.helm.settings.starCatalog` in the page bootstrap. It contains only the
[manifest](#file-and-manifest). There is no manifest request and no copy of the rows
in the HTML. A warm manifest lookup skips the catalog query and the full JSON cache
entry.

The [Stars provider](../../src/Helm/Stars/Provider.php) binds the
[repository contract](../../src/Helm/Stars/Contracts/CatalogRepository.php) to
[CachedCatalogRepository](../../src/Helm/Stars/CachedCatalogRepository.php) wrapped
around [WpdbCatalogRepository](../../src/Helm/Stars/WpdbCatalogRepository.php). A
manifest hit reads only the metadata. On a miss the decorator asks the database
repository for one snapshot, then stores the exact JSON under its digest before
publishing the manifest. Both entries expire after one day. The manifest key
includes the Origin ID, format version and the last change to the
`helm_star_catalog` cache group. An edit during generation prevents a stale build
from becoming current. Simultaneous misses can repeat the same read.

[CatalogInvalidator](../../src/Helm/Stars/CatalogInvalidator.php) advances the group
revision for star post and metadata changes, star links, system coordinates and
completed seeds. Ship and waypoint changes leave it alone. The next read builds the
new version on demand. Older entries expire normally and cannot be served through a
superseded URL. A direct database import that bypasses those hooks must call
`do_action('helm_star_catalog_changed')` after it commits. Operators can force a
rebuild on the next visit with `wp eval 'do_action("helm_star_catalog_changed");'`.
This does not flush other cache groups or require a file export.

Use the advertised URL for an authenticated GET to `/helm/v1/star-catalog/{sha256}`.
The endpoint checks the current digest before serving bytes. A superseded URL
returns 404. A missing or damaged payload triggers one rebuild. HTTP responses are
private and marked `no-store` so access can be checked again. Datacore owns browser
reuse. Without persistent caching or after a failed build, the manifest is null and
paginated REST remains available. Check the Helm log for `catalog.build_failed` if
publication fails.

## Export an Origin

Run WP-CLI on the selected site after star generation finishes. Choose an existing
writable directory outside the web root. The first command replaces the named file.
The second only compares it with the current database and exits with an error if the
file is missing, stale or corrupt.

```sh
wp helm export catalog /path/to/sky.json
wp helm export catalog /path/to/sky.json --check
```

The provider gives [CatalogExport](../../src/Helm/Stars/CatalogExport.php) the
database repository directly. This lets both CLI commands detect changes that
bypassed cache invalidation. The repository reads posts, metadata, celestial links
and system coordinates in one statement. It includes a system only if it contains a
published star without a password. It skips private companions and waypoints. A
broken link from a published star, invalid data or a query failure stops the export.
The exporter checks the temporary file's SHA-256 before renaming it in the
destination directory. The CLI does not publish the file or change what the Bridge
downloads.

## Browser storage and recovery

The map and direct Timeline entry start the same WordPress data resolver. The
[loader](../../resources/packages/nav/src/load-navigation.ts) compares the manifest
with the stored Origin, digest and completed sync marker. A cold visit downloads the
public catalog, the pilot's private nodes and their edges in parallel. A changed
digest replaces the public rows and reconciles the current pilot's discoveries.
Other pilots keep their own records in the same Origin.

Datacore opens one native IndexedDB database per site and Origin in each browser
profile. The first visit after upgrading rebuilds the cache from WordPress. Legacy
OPFS files remain untouched. An older plugin can rehydrate its own cache from
WordPress on rollback.

Tabs coordinate downloads through a Web Lock. An IndexedDB transaction commits the
verified rows, metadata and revision together. The writing tab updates locally and
sends a change signal over BroadcastChannel. Peers read their own records from the
shared database. Returning to a tab checks the stored revision in case it missed a
signal. If storage fails, check site storage permissions, close older Helm tabs and
reload. Avoid clearing unrelated site data.

Datacore v2 discards unscoped rows on first open. Hidden nodes, their stars, edges
and discovery metadata are keyed by pilot. A warm visit checks local edge counts and
the last discovery against `HEAD /helm/v1/edges`. A mismatch triggers an edge
refresh. Targeted edge updates fetch missing endpoints via
`/helm/v1/nodes?include=…`. A position alone grants no connection. A missing
required endpoint aborts the update and preserves the previous graph.

The authenticated node API returns public locations and the pilot's own discoveries.
Use `GET /helm/v1/nodes?visibility=hidden` for a complete private refresh on every
visit. Follow `X-WP-TotalPages` and compare the returned rows even when the edge
count and timestamps match. A pilot may know an isolated node. HEAD reports visible
totals only and cannot detect a same-count replacement. Use `visibility=public` for
public rows alone. Undiscovered and missing nodes both return 404, including star
links.

For a missing manifest, the Bridge can use the existing paged cache. A cold load
without a manifest or a failed catalog download falls back to pages of all
authorized nodes with embedded stars. This includes isolated discoveries. Look for
`nav.catalog_failed` with stage `manifest`, `download` or `decode` in the client
log. A successful fallback clears the digest so the next visit with a valid manifest
retries the catalog. A failed import rolls back.

Opening Settings reads the local counts, Origin, digest and last sync time from
Datacore without loading the map. **Sync Datacore** explicitly refreshes the
catalog, private nodes and routes through the Bridge loader, with the same paged
REST fallback. The elapsed time measures that manual refresh, excluding page startup
and rendering the star map.

To roll back catalog delivery while retaining the current plugin, supply a null
`starCatalog` setting. The first visit after a catalog import will use paged REST.
No schema change or player data reset is required.

## Format choice

The [browser comparison](../ideas/binary-star-catalog.md#bridge-comparison) led to
compact JSON. The earlier binary prototype remains a benchmark alternative. Its
format number has no meaning for this JSON file.

## File and manifest

Use UTF-8 JSON with no BOM, indentation or trailing newline. The encoder writes the
fields in the order shown, with unescaped Unicode and slashes. It sorts each table
by ascending numeric ID. The encoder uses PHP's round-trip precision for radius and
mass, then restores the site's setting even if encoding fails. An empty snapshot is
valid.

```json
{ "version": 1, "systems": [], "stars": [] }
```

The separately supplied manifest describes the exact uncompressed file. The URL can
change independently. Cache by Origin and digest. Adding a star changes the digest.
A change to row layout or units requires a new format version.

| Field              | Meaning                                           |
| ------------------ | ------------------------------------------------- |
| `origin`           | Origin ID supplied by the Bridge                  |
| `url`              | Authenticated download URL supplied by the Bridge |
| `version`          | Integer 1, also present in the file               |
| `systems`, `stars` | Exact nonnegative counts, at most 100,000 each    |
| `bytes`            | Uncompressed UTF-8 byte length, at most 16 MiB    |
| `sha256`           | Lowercase hexadecimal SHA-256 of those bytes      |

The size and row limits are initial client memory safeguards. A downloader must
bound the body while reading it. Pass the original HTTP response to the
[decoder](../../resources/packages/nav/src/catalog.ts). It checks manifest limits
before allocation, cancels an overlong decompressed stream and checks the length and
digest before parsing. It validates both tables and returns the existing `NavNode[]`
and `Star[]` models only on success. It performs no cache writes. Keep the last
complete cache on failure and use the existing REST sync when a snapshot cannot be
used.

## System rows

Each row has five fields. Node type is always `system`.

| Index | Value                                                        |
| ----- | ------------------------------------------------------------ |
| 0     | Origin node ID                                               |
| 1–3   | Signed integer x, y and z in ten-thousandths of a light-year |
| 4     | UTC Unix seconds or null. Zero means 1970-01-01 00:00:00 UTC |

## Star rows

Each row has eleven fields. Post type is always `helm_star`.

| Index | Value                                                                |
| ----- | -------------------------------------------------------------------- |
| 0     | Star post ID                                                         |
| 1     | Existing system node ID                                              |
| 2     | Display title, or null to use the catalog ID verbatim                |
| 3     | Nonempty string catalog ID                                           |
| 4     | Spectral class string or null                                        |
| 5–6   | Radius and mass in REST units, each a finite number or null          |
| 7     | Primary flag, integer 0 or 1                                         |
| 8–10  | Signed integer x, y and z offsets from the system, in the same units |

IDs are positive safe integers. Coordinate integers, offsets and their sums must
also fit in JavaScript's safe integer range. Reject coordinates that would lose
precision on conversion. Add offsets before dividing by 10,000. For example, system
x of −12,345 plus offset −1 yields −1.2346 light-years. The map uses the system's
position. Details can display each companion's position. Preserve primary flags as
supplied.

## Verification

The [reference bytes](../../tests/_data/fixtures/star-catalog/v1.json) and
[expected records and digest](../../tests/_data/fixtures/star-catalog/v1.expected.json)
cover sparse IDs above 32 bits, negative coordinates, an offset companion, Unicode
titles, null values and epoch zero. The empty pair covers both empty tables. PHP
must produce identical bytes from reversed inputs. TypeScript must reconstruct every
expected field. A wrong version, digest or count, a malformed row, duplicate ID or
unresolved reference fails the whole snapshot.

```sh
bin/test-wpunit Stars
bin/test-wpunit Rest/CatalogControllerTest.php
bun run test resources/packages/nav/src/catalog.test.ts
```

In a read-only local comparison the v1 encoder produced 371,174 bytes for 3,873
systems and 4,060 stars. Node 20.19.6 gzip level 9 produced 93,503 bytes. Decoding
matched every corresponding REST model field. The original benchmark prototype used
decimal system coordinates and different ordering. Its timings estimate the approach
before integration.

## Export and lookup measurements

A fresh seeded Origin produced 371,171 bytes for 3,873 systems and 4,060 stars. Two
exports matched each other and the same encoder applied to eight authenticated REST
pages. One timed export query and encoding took 127 ms in WP-CLI. This excludes
WordPress startup and disk writes.

Using that export with Node 20.19.6, the median of 11 runs after one warmup was 6.56
ms from a local Response through digest verification and decoding. The following
medians use 100 varied lookups per run against in-memory wa-sqlite and the decoded
arrays. Map reads used 1,000 lookups per run. Map construction is the cost for the
entire table.

| Key          | SQLite lookup | Array search | Map lookup | Build Map |
| ------------ | ------------: | -----------: | ---------: | --------: |
| Node ID      |       17.5 µs |       9.9 µs |    0.11 µs |    153 µs |
| Star post ID |       12.1 µs |       9.8 µs |    0.09 µs |    146 µs |
| Catalog ID   |      184.0 µs |      32.4 µs |    0.10 µs |    142 µs |

The historical SQLite build used primary keys for node and star IDs. The catalog ID
lookup scans the table, but selection uses a post ID. No extra indexes were
retained. These measurements exclude network, worker messaging and OPFS latency.

## Integrated browser measurements

On the same seeded Origin, Chromium selected Proxima Centauri and opened its context
menu on cold and warm visits. The throttled comparison used 80 ms latency, 10 Mbps
down and 5 Mbps up with three fresh browser contexts per build. The test waited for
the search input on animation frames before filling it, avoiding Playwright's retry
delays. Times are medians in milliseconds from navigation start.

| Visit        | First sky request | Canvas | Target menu | Sky requests | Encoded body bytes |
| ------------ | ----------------: | -----: | ----------: | -----------: | -----------------: |
| Paged cold   |             2,160 |  5,001 |       5,067 |            8 |          2,221,320 |
| Catalog cold |             2,184 |  2,889 |       2,973 |            1 |            371,171 |
| Paged warm   |                 — |    473 |         525 |            0 |                  0 |
| Catalog warm |                 — |    481 |         537 |            0 |                  0 |

Cold selection improved by 41%. Most remaining time elapsed before the first catalog
request. The two warm medians differ by 12 ms across a small sample. The warm
catalog visit sent only an edge HEAD for navigation. The active route check used
simulated ship responses in a separate browser session. It verified both waypoints
and the remaining path on reload. See
[nav-46](../../.plans/tasks/nav-46-verify-star-catalog-loading-and-recovery.md) for
outstanding measurements.
