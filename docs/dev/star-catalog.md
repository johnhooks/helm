# Bridge star catalog v1

A snapshot holds the shareable **system nodes and stars of one Origin**.
WordPress remains authoritative. The caller of the
[PHP encoder](../../src/Helm/Stars/CatalogSnapshot.php) must supply only
shareable systems and published stars. Never put waypoints, routes,
discoveries, ship state or hidden systems in this file. Publication and
Bridge loading are separate steps in the [milestone](../../.plans/star-catalog.md).

The [browser comparison](../ideas/binary-star-catalog.md#bridge-comparison)
led to compact JSON. The earlier binary prototype remains a benchmark
alternative. Its format number has no meaning for this JSON file.

## File and manifest

Use UTF-8 JSON with no BOM, indentation or trailing newline. The encoder
writes the fields in the order shown, with unescaped Unicode and slashes.
It sorts each table by ascending numeric ID. The encoder uses PHP's
round-trip precision for radius and mass, then restores the site's setting
even if encoding fails. An empty snapshot is valid.

```json
{"version":1,"systems":[],"stars":[]}
```

The separately supplied manifest describes the exact uncompressed file.
The URL can change independently. Cache by Origin and digest. Adding a
star changes the digest. A change to row layout or units requires a new
format version.

| Field | Meaning |
| --- | --- |
| `version` | Integer 1, also present in the file |
| `systems`, `stars` | Exact nonnegative counts, at most 100,000 each |
| `bytes` | Uncompressed UTF-8 byte length, at most 16 MiB |
| `sha256` | Lowercase hexadecimal SHA-256 of those bytes |

The size and row limits are initial client memory safeguards. A downloader
must bound the body while reading it. The [decoder](../../resources/packages/nav/src/catalog.ts)
checks the received buffer and digest before parsing, validates the two
tables and returns the existing `NavNode[]` and `Star[]` models only on
success. It performs no cache writes. Keep the last complete cache on
failure and use the existing REST sync when a snapshot cannot be used.

## System rows

Each row has five fields. Node type is always `system`.

| Index | Value |
| --- | --- |
| 0 | Origin node ID |
| 1–3 | Signed integer x, y and z in ten-thousandths of a light-year |
| 4 | UTC Unix seconds or null. Zero means 1970-01-01 00:00:00 UTC |

## Star rows

Each row has eleven fields. Post type is always `helm_star`.

| Index | Value |
| --- | --- |
| 0 | Star post ID |
| 1 | Existing system node ID |
| 2 | Display title, or null to use the catalog ID verbatim |
| 3 | Nonempty string catalog ID |
| 4 | Spectral class string or null |
| 5–6 | Radius and mass in REST units, each a finite number or null |
| 7 | Primary flag, integer 0 or 1 |
| 8–10 | Signed integer x, y and z offsets from the system, in the same units |

IDs are positive safe integers. Coordinate integers, offsets and their
sums must also fit in JavaScript's safe integer range. Reject coordinates
that would lose precision on conversion. Add offsets before dividing by
10,000. For example, system x of −12,345 plus offset −1 yields −1.2346
light-years. The map uses the system's position. Details can display
each companion's position. Preserve primary flags as supplied.

## Verification

The [reference bytes](../../tests/_data/fixtures/star-catalog/v1.json)
and [expected records and digest](../../tests/_data/fixtures/star-catalog/v1.expected.json)
cover sparse IDs above 32 bits, negative coordinates, an offset companion,
Unicode titles, null values and epoch zero. The empty pair covers both
empty tables. PHP must produce identical bytes from reversed inputs.
TypeScript must reconstruct every expected field. A wrong version, digest
or count, a malformed row, duplicate ID or unresolved reference fails the
whole snapshot.

```sh
bin/test-wpunit Stars/CatalogSnapshotTest.php
bun run test resources/packages/nav/src/catalog.test.ts
```

In a read-only local comparison the v1 encoder produced 371,174 bytes
for 3,873 systems and 4,060 stars. Node 20.19.6 gzip level 9 produced
93,503 bytes. Decoding matched every corresponding REST model field.
The original benchmark prototype used decimal system coordinates and
different ordering. Its timings estimate the approach before integration.
