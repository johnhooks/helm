---
status: done
area: simulation
priority: p2
depends_on:
    - shiplog-04-narrate-discoveries-from-public-facts
    - shiplog-05-publish-delayed-departure-comments
---

# Recognize shared system history

## Problem

Several captains contribute to one public log. A record of their visits can say
something about the place that no single expedition can. Recent phrasing alone
cannot tell a captain that the log has been quiet for a month or that several other
names have appeared since their last report.

## Proposed solution

Consider approved ship entries at publication time. Describe gaps between reports
and returning signatures. Keep the existing rules for earning a comment and
announcing first arrivals. Keep identifiers and unpublished activity out of
narration. See the
[examples](../../docs/ideas/public-star-pages.md#the-history-of-a-place).

## Acceptance criteria

-   Show a busy system, a sparse one, a lone returning ship and several reports from
    the same ship. Count distinct signatures once.
-   Ignore ordinary comments, other systems and unapproved entries. An incomplete
    history cannot establish a return or an all-time first.
-   Distinguish a quiet log from an empty system. Keep transit silent.
-   Read 1,000 generated entries by system, revise and repeat with 10,000. Check
    that rare events survive repeated wording and that factual reports remain the
    norm. Keep samples out of public feeds.
