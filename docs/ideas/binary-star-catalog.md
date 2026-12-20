# Prebuild the star catalog for the Bridge

A new pilot currently downloads eight pages of nodes and embedded stars before the
first map is usable. Most of that sky is the same for every pilot on an Origin.
Build it once when the catalog changes and let the browser reuse it across visits.
See the [milestone](../../.plans/star-catalog.md).

The selected [v1 contract](../dev/star-catalog.md) uses compact JSON. The binary
format below documents the comparison prototype.

## What belongs in the file

Include only shareable system nodes and their published stars, including companions.
Preserve the Origin's node and star IDs. Exclude waypoints, hidden systems, edges,
discoveries, player data and ship locations. A pilot can be mid-jump at a waypoint
even with a complete catalog.

Keep [Datacore](../../resources/packages/datacore/src/stars.ts) for local queries.
The map draws primary stars at system coordinates. System details also need the
individual stars and their own positions. Player edges join node IDs, so a catalog
refresh must preserve their endpoints. Resolve missing endpoints through authorized
requests before exposing a route. A shared file must never grant knowledge of a
connection.

## Size experiment

A local sample had 3,877 nodes. The static encodings included 3,873 systems and
4,060 stars, of which 3,679 were marked primary. Four other nodes were excluded. The
REST baseline used eight pages of up to 500 nodes with `_embed=helm:stars`.

| Representation           | Raw bytes | Gzip bytes |
| ------------------------ | --------: | ---------: |
| Eight REST responses     | 2,199,524 |    193,183 |
| One compact JSON catalog |   382,152 |     96,145 |
| One binary catalog       |   263,665 |     78,403 |

These are payload sizes from a local encoding experiment. Gzip was applied to each
REST response separately and to each snapshot as a whole. The REST responses also
include links and non-system nodes. Removing that overhead and consolidating
requests accounts for much of the saving. Binary saved another 17,742 compressed
bytes over compact JSON. Measure actual transfer, decode, import and interaction
time before choosing a shipping format.

## What compact JSON changes

Gzip can compress any of these representations. It restores the original bytes
before the browser parses them. The compact prototype changes which bytes we produce
in the first place. It stores two tables, systems and stars, with one array per
record. The schema defines the field order.

For example, Sol's star row is `[5,1,"Sol","SOL","G",1,1,1,0,0,0]`. If a title
matches its catalog ID exactly, the third slot is null. Node and star types are
implicit. Use UTC seconds for dates and offsets from the system for star positions.
Most offsets are zero. The decoder restores the existing model before import. The
wire format section below lists the fields in order.

A second experiment used the same 3,873 systems and 4,060 stars in each case. Plain
objects and positional arrays both contained all the original fields, including
types, absolute coordinates, names and timestamp strings. All four representations
omitted REST links and waypoints. This run used Node 20.19.6 gzip level 9
throughout. The earlier size experiment used a different encoder, so compare sizes
within each table.

| Same catalog                 | Raw bytes | Gzip bytes | Gzip build | Browser inflate |
| ---------------------------- | --------: | ---------: | ---------: | --------------: |
| JSON objects                 | 1,193,308 |    182,644 |    29.1 ms |          1.6 ms |
| JSON arrays with every field |   619,647 |    158,309 |    19.9 ms |          1.2 ms |
| Compact JSON arrays          |   382,152 |     95,086 |    13.9 ms |          0.7 ms |
| Binary columns               |   263,665 |     86,852 |    13.1 ms |          0.5 ms |

Compression is a median of 25 calls to `gzipSync`. The browser numbers are medians
of 35 in-memory runs through Chromium's `DecompressionStream` including stream
setup. These measure the cost of inflating local bytes separately from the network.
JSON parsing and object reconstruction are additional work. With precompressed files
the server can pay the build cost once per revision.

Removing field names saved 24,335 bytes after gzip. Omitting or encoding repeated
values saved another 63,223. Binary saved a further 8,234 bytes. The most useful
reduction came from using relationships in the data, such as a star sharing its
system's coordinates.

## Bridge comparison

The temporary browser benchmark ran five rounds per network profile against Helm at
`93315b2`. Each round rotated the order of the five strategies and paired a fresh
signed-in context with a warm visit. The endpoint was a visible Proxima Centauri
target menu after searching from Sol. These are median milliseconds since navigation
start across 100 visits. Compare rows within this run. The earlier baseline used
Playwright polling to drive search, while this run selected the matching result on
the next animation frame.

| Strategy           | Local cold | Local warm | Throttled cold | Throttled warm |
| ------------------ | ---------: | ---------: | -------------: | -------------: |
| Eight REST pages   |      1,154 |        382 |          5,002 |            575 |
| Compact JSON       |        712 |        370 |          2,727 |            589 |
| Binary             |        733 |        376 |          2,710 |            574 |
| Early compact JSON |        721 |        380 |          2,714 |            593 |
| Early binary       |        738 |        388 |          2,701 |            594 |

The existing node responses transferred 2,199,524 body bytes without gzip. Each
prototype fetched one precompressed file from a loopback server plus an
authenticated 1,440-byte waypoint response in parallel. Every strategy kept the
Bridge's real edge requests and Datacore writes. Every system and star field matched
the REST model after reconstruction. The snapshot includes neither the four
waypoints nor the pilot's routes. The benchmark used a seeded development sky with
no restricted systems. A production export still needs explicit visibility checks.

This compares delivery strategies. It changes request count, server work, payload
and compression together. It cannot assign all of the saving to one factor. Local
median decode and reconstruction took 8 ms for compact JSON and 12 ms for binary. On
the slower connection they took 9 and 11 ms. The first Datacore transaction took
about 70 ms in both cases. Preloading the file before Bridge startup still decoded
it on warm visits even when the HTTP cache transferred zero bytes.

**Recommendation.** Start with a versioned, precompressed compact JSON snapshot
loaded on a cache miss. Keep authenticated waypoint and edge sync independent.
Revisit binary with a larger sky or a decoder that can avoid constructing thousands
of objects. These small samples do not show a consistent interaction advantage for
binary or eager loading. The earlier startup timeout did not recur. The test used an
idle ship and does not establish behavior during a jump or while streaming a partial
sky.

## Prototype wire format, version 1

All multibyte values are little-endian. The 16-byte header contains ASCII `HELM`,
then three unsigned 32-bit integers for format version, system count and star count.
Columns follow in the order below. Each contains one value per row of its table.
There is no padding or embedded lookup index.

| Table   | Ordered columns                                                                        | Implicit fields         |
| ------- | -------------------------------------------------------------------------------------- | ----------------------- |
| Systems | `id, x, y, z, created_at`                                                              | `type = system`         |
| Stars   | `id, node_id, title, catalog_id, spectral_class, radius, mass, is_primary, dx, dy, dz` | `post_type = helm_star` |

Each column starts with a single ASCII tag.

| Tag | Bytes after the tag                                                                                                         |
| --- | --------------------------------------------------------------------------------------------------------------------------- |
| `i` | Unsigned 32-bit scale, then signed 32-bit values. Divide by the scale to decode. Reserve −2,147,483,648 for null.           |
| `f` | IEEE 754 binary64 values. NaN represents null.                                                                              |
| `d` | Unsigned 32-bit byte length, then a UTF-8 JSON array of strings or nulls, then one unsigned 8-bit dictionary index per row. |
| `s` | For each row, an unsigned 16-bit byte length and UTF-8 bytes. Length 65,535 represents null with no following bytes.        |

Use the smallest power of ten that round-trips the whole numeric column as scaled
integers. Use doubles when no such scale fits. IDs, flags, UTC Unix seconds and
integer offsets use scale one when encoded as integers. Never approximate an ID. The
prototype encoded a missing creation time as zero. Use an explicit null in the
contract so the Unix epoch stays distinct. Use a dictionary for fewer than 256
distinct string values.

A null title means use the catalog ID. In the sample, 3,902 titles matched their
IDs. Encode primary status as 0 or 1. For each axis the prototype stored the
difference in ten-thousandths of the Origin coordinate unit.

```text
dx = round(star.x * 10000) - round(system.x * 10000)
star.x = (round(system.x * 10000) + dx) / 10000
```

All sampled coordinates, masses and radii fit at four decimal places. 3,881 stars
shared their system position exactly. Reject a lossy offset or overflow and use the
existing sync until a compatible format can represent it. Verify the decoded values
against the REST models. Bound counts and lengths before allocation and check every
reference. Use unaligned reads where necessary.

## Publication and reuse

Build a deterministic snapshot per Origin after seeding or editing the catalog.
Validate it before switching the manifest in the Bridge bootstrap. Include the
format version, counts, uncompressed byte length, SHA-256 digest and URL such as
`stars.<sha256>.bin`. Hash the uncompressed bytes so HTTP compression can vary. A
new star changes the content hash without requiring a new format version. Replace
the complete snapshot when its hash changes. Do not rebuild for a ship movement or a
new waypoint.

Keep the last valid cache through failed transfers and imports. Honor visibility
changes when serving old versions. Fall back to the existing REST path for
unavailable, corrupt or unsupported files. Measure lookup by node ID, star ID and
catalog ID before adding another index. Compare with the existing SQLite queries and
include the cost of building any lookup tables. Keep the public theme's opt-in map
contract independent.
