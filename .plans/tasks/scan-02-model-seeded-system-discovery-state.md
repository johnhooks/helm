---
status: draft
area: exploration
priority: p2
depends_on:
    - scan-01-define-initial-system-discoveries
---

# Model seeded system discovery state

## Problem

A reproducible system seed can describe starting contents, but it cannot also
represent what each player knows and what other ships have consumed. Revealing
all generated contents leaks discoveries. Regenerating an exhausted object from
its original seed would restore its rewards.

## Proposed solution

Separate deterministic starting contents, player-owned discoveries, and shared
changes to world objects. Give each candidate a stable identity within its system
and generation version. Keep generation server-side. A scan must not advance a
shared seed or discovery cursor that changes another player's candidate pool.

Reuse the existing system generator where it matches the chosen catalog. It
already generates planets and asteroid belts; stations are placed deliberately
and anomalies are currently event-driven. Do not silently change those policies
or generate every proposed discovery type to complete this foundation.

Persist shared availability or consumption independently of player knowledge.
Store only the world state needed to preserve changes rather than copying an
entire generated system for every player. Keep identities and remaining quantities
stable across reloads, repeat generation, and retries. An implementation change
must not accidentally resurrect an exhausted reward.

Record discoveries per player and object, shared across that player's ships.
Prevent duplicate discovery records with storage-level uniqueness. Store what the
player learned and when they observed it. Two players can independently know the
same object. Another player's actions must not silently refresh those historical
observations or disclose undiscovered objects.

Keep distinct object models where their behavior differs. The existing celestial
table remains a location association rather than a universal gameplay-state store.
Wrecks may reuse ships and inventory; deposits need their own shared quantities.
The removed map prototype's arrival-time reveals and whole-map snapshots are not
requirements for this model. Choose storage around the exploration actions.

Verify repeatability, player isolation, duplicate discovery attempts, and
consumption surviving regeneration. Include two players sharing one world object
while retaining different observations of it.

Part of [system discoveries](../system-discoveries.md).
