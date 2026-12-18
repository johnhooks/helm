---
status: active
area: dev
priority: p1
depends_on:
    - shiplog-01-open-public-star-pages
    - shiplog-03-select-one-story-per-visit
    - shiplog-04-narrate-discoveries-from-public-facts
---

# Publish delayed departure comments

## Problem

Publishing immediately can expose a pilot’s movements. A scheduling failure
must not reverse travel, and a repeated delivery must not duplicate an
entry or override a moderator.

## Proposed solution

Capture the ship name and story in the jump’s private state. Schedule
[publication](../../src/Helm/ShipLog/Publisher.php) by jump ID after a full
hour, rounded up to the next UTC hour. Use the actual publication time.
Post one approved comment on the public primary star of the system left,
under the ship name with no WordPress account link.

Keep narration outside the publication lock. Preserve the jump on delivery
failure. Log the operation, relevant IDs and cause privately so an operator
can retry using the [documented hook](../../docs/ideas/public-star-pages.md#first-implementation).

## Acceptance criteria

-   A 10:47 UTC transfer and an 11:00 UTC transfer are both eligible at
    12:00 UTC. Neither appears early. Both ships can publish in that batch.
-   A rolled-back transfer, private or protected star, missing ship or
    waypoint without a star produces no public entry.
-   Race two deliveries and replay after moderation. Verify one comment,
    preserved moderation and unchanged game state.
-   Simulate scheduling and comment storage failures. Confirm safe replay
    after the cutoff and no orphaned comment without a delivery marker.
