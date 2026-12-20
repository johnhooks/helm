# Public star pages and ship logs

In progress on `feat/public-star-pages`. Guests can already explore stars and read
approved comments. The next goal is to follow one real discovery from a pilot’s
private Timeline to a delayed public entry on the star the ship left. See the
[design and example logs](../docs/ideas/public-star-pages.md).

## The visit to prove

Peregrine spends three days at Proxima Centauri. Twice it runs out of power trying
to chart a passage. The third attempt succeeds. The pilot leaves along a familiar
route at 10:47 UTC.

A reader watching Proxima sees nothing new before 12:00 UTC. When the scheduled job
runs, the page and feed gain one entry under Peregrine’s name. The reader learns
about the difficult discovery. The destination, exact departure time and pilot
account stay private. A second delivery changes nothing. A returning pilot who only
stopped to recharge leaves no entry.

## Delivery order

1. [Open public star pages](tasks/shiplog-01-open-public-star-pages.md). Implemented
   locally. Helm owns public permalinks, catalog lookup and the map controls. The
   Origin theme owns the page layout, browser navigation, comment list and feed
   links.
2. [Identify newly charted passages](tasks/shiplog-02-identify-newly-charted-passages.md).
   Establish what the pilot actually learned, including partial progress carried
   into a retry.
3. [Select one story per visit](tasks/shiplog-03-select-one-story-per-visit.md).
   Keep each ship’s work separate and close the visit on the first successful
   transfer.
4. [Narrate the discovery](tasks/shiplog-04-narrate-discoveries-from-public-facts.md)
   using public facts and a pilot-selected voice. See the
   [reading test](../docs/dev/ship-logs.md).
5. [Publish one delayed comment](tasks/shiplog-05-publish-delayed-departure-comments.md)
   and prove that a failed job or retry cannot change the journey.
6. [Recognize shared system history](tasks/shiplog-08-recognize-shared-system-history.md).
   Read the system as a sequence of contributions from different ships. Choose the
   event before choosing its wording. Write permanent log prose in English and
   localize the interface.
7. [Check what observers can infer](tasks/shiplog-06-check-public-logs-against-detection.md)
   and verify the same visit through the Origin theme.

## Origin handoff

The companion board tracks the existing page and map in `stars-01`, the empty log
wording in `stars-02` and the site verification in `stars-03`. Use a plugin revision
containing the publisher for the last check. A test that inserts a comment directly
proves rendering only.

## Completion criteria

-   A signed-out reader can share a permalink, navigate between stars, use Back and
    page through a log without losing the map. The page and its links also work
    without JavaScript.
-   Replay the Proxima visit alongside a familiar route, an unfinished scan, a
    rejected jump and a jump that fails after its first leg. Compare the private
    history, scheduled jobs and published entries.
-   Verify one public entry per qualifying visit on the primary star. Check a
    protected star, concurrent delivery, a failed publication and a moderator
    removing an entry.
-   Record the tested plugin and theme revisions, publication times and privacy
    findings. Decide whether the current delay and attribution are appropriate for a
    sparsely visited system.

## Later decisions

[Explore longer system histories](tasks/shiplog-09-explore-longer-system-histories.md)
when there are enough public entries to evaluate milestones and returns.

[Compare optional model narration](tasks/shiplog-07-compare-optional-model-narration.md)
after the procedural stories are readable as a collection. Keep that experiment
outside the completion criteria. Leave pilot-written comments, claims of a first
passage across the Origin and backfilling old visits for separate decisions. The
proposed [ship event ledger](tasks/ship-01-add-ship-event-ledger.md) is independent
of this milestone.
