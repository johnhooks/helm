---
status: done
area: navigation
priority: p2
---

# Preserve the catalog when opening Settings

## Problem

Opening Settings after a successful Bridge load triggers an unnecessary sync. The
[admin provider](../../src/Helm/Admin/Provider.php) supplies the manifest only to
the Bridge. [Settings](../../resources/packages/admin-settings/src/index.tsx)
resolves star nodes on mount. With a stored catalog digest and no manifest, the
[loader](../../resources/packages/nav/src/load-navigation.ts) fetches system pages
and clears the digest. Returning to the Bridge downloads the same catalog again.

## Reproduction

In a fresh browser session with persistent object caching, open the Bridge, visit
Settings twice, then return to the Bridge. Leave the manual sync button alone. At
`c8d575f` the first Settings visit fetched eight system pages and the pilot's edges.
The second checked only edge freshness. The Bridge then fetched the unchanged
catalog again.

One observed run took about 20 seconds across the eight requests. The redundant
downloads reproduced locally. The long gaps between requests did not. Their cause
remains unknown.

## Resolution

Settings reads Datacore metadata and compares the saved digest with the preloaded
manifest. Manual sync uses the same loader as the Bridge and requests fresh routes
for the signed-in pilot.

## Verification

On a local Origin with persistent caching, a fresh Bridge visit fetched one catalog
and one route collection. Two Settings visits made no map requests. Returning to the
Bridge made only an edge freshness check. Manual sync fetched one catalog and one
route collection. The [browser regression test](../../tests-e2e/catalog.spec.ts)
exercises metadata reads and manual sync across Datacore restarts.
