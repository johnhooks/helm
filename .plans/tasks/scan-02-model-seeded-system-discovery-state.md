---
status: done
area: exploration
priority: p2
depends_on:
    - scan-01-define-initial-system-discoveries
---

# Separate seeded contents, private discoveries and shared consumption

## Problem

A repeatable generator alone cannot preserve depleted resources or private knowledge.

## Proposed solution

Reuse SystemGenerator for structures and derive a separate versioned resource seed. Store player observations in helm_system_knowledge, finite reserves in helm_resource_deposits and explicit wreck eligibility in helm_derelicts. Wreck records refer to actual ship state and inventory. Keep celestials unchanged. Serialize first materialization within a system and consumption on each shared target. Retain exhausted rows and historical player snapshots. No seed replay may replenish consumed rewards.

Implemented locally as part of [the playable prototype](../system-discoveries.md). Final gameplay balance is deferred.

## Application integration

Bind SystemCatalog and DiscoveryRepository to WordPress adapters in production
and memory adapters in simulation. Keep CandidateGenerator and DerelictBlueprint
shared. Gameplay services and action resolvers must not contain storage SQL or
WordPress identity writes. Database adapters use current locking reads for
materialization and consumption. See [the integration review](../../docs/dev/system-discovery-review.md).
