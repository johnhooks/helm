# Add system discoveries without a map

Give exploration a useful first loop through system scanning and a table of known
findings. The first playable target is survey, discover a resource deposit, and
mine it. Keep the catalog small and decide its contents before adding mechanics.

The [idea document](../docs/ideas/system-discoveries.md) captures the evolving data
model and wreck-as-ship proposal. These are design inputs, not settled schemas.

## Agreed boundaries

-   Fixed seeds describe starting world contents and stable object identities.
    Scanning does not advance a shared seed or consume the next global discovery.
-   Discovery records belong to individual players. Different players may find the
    same object; a discovery does not claim or reserve it.
-   Shared world state preserves extraction and other consumption. Replaying the
    seed does not replenish an exhausted reward.
-   Recorded knowledge is historical. Another player's activity does not silently
    update what you observed. Availability is rechecked when you act on it.
-   Concurrent scans can both succeed. Storage uniqueness prevents duplicate records
    for one player, and atomic extraction prevents awarding the same final units
    twice. Retried actions cannot repeat costs or rewards.
-   Keep the star map as the main navigation interface. Use a table of known system
    discoveries and existing ship action cards. A system map can later display the
    same records if spatial interaction becomes useful.

## Task sequence

1. [Define initial discoveries](tasks/scan-01-define-initial-system-discoveries.md).
2. [Model world state and private knowledge](tasks/scan-02-model-seeded-system-discovery-state.md).
3. [Add timed system surveys](tasks/scan-03-add-player-system-survey-actions.md).
4. [List known discoveries](tasks/scan-04-list-known-system-discoveries.md).
5. [Mine one shared resource deposit](tasks/scan-05-mine-shared-resource-deposits.md).

All five tasks are drafts. The first task chooses the initial content and bounds
the decisions needed by the later tasks. Existing generator types are inputs to
review. The system-map prototype has been removed; its arrival-time reveals,
whole-map snapshots, and storage choices are not implementation requirements.

Salvageable equipment, unidentified contacts, planet naming, discovery credit,
map trading, replenishment, and dynamic events remain later possibilities. Do not
implement them as prerequisites for the first survey-to-mining loop.
