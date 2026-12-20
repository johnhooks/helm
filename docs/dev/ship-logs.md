# Reading the system logs

A system log belongs to the star. Several captains may report the same
ordinary work, and a reader may see a page of reports in one sitting.
Keep the reports easy to scan. Let a rare detail stand out.

## A page from the experiment

These are consecutive entries for system 47 in the seeded run. Day zero
is the first simulated publication day. Read down the ship column to
see what ship 11 can learn on its return.

| Day | Ship | Public text                                                                        |
| --: | ---: | ---------------------------------------------------------------------------------- |
|   0 |   11 | First recorded arrival. The wreck yielded salvage.                                 |
|   3 |   35 | Logged a discovery after an empty scan.                                            |
|  18 |    4 | Recovered equipment and added to the survey log.                                   |
|  20 |    1 | Passage charted in 2 attempts.                                                     |
|  23 |    0 | We mapped the passage on try 3 after 2 power interruptions.                        |
|  32 |   15 | My first visit to this system.                                                     |
|  37 |   19 | We found a direct passage.                                                         |
|  40 |   11 | An empty scan, then a new find. Counted 6 distinct signatures between our reports. |

## What the captain knows

[VisitHistory](../../src/Helm/ShipLog/VisitHistory.php) decides which
visits earn an entry and freezes their facts and voice at departure.
[CommentVisitRepository](../../src/Helm/ShipLog/CommentVisitRepository.php)
reads approved ship comments when publication becomes due. The ship’s
previous reports at any star can influence phrasing. Only the public log
at this star supplies historical observations.

[SystemHistory](../../src/Helm/ShipLog/SystemHistory.php) uses up to 36
recent entries here and up to 36 from this ship across the map. Reports
appear in publication order, newest first. A report held for moderation,
another ship’s private actions and an unpublished departure are outside
this history.

-   A gap of at least 30 full days since the last report can earn a line
    about the silence. This says nothing about current occupancy.
-   If the same ship last signed here at least 30 days ago under the same
    name, it can mention at least two distinct intervening signatures.
    Repeated signatures count once. A missing boundary, a rename or the
    same name on another ship prevents the comparison.
-   The same signature and 30-day boundary also let a ship compare
    discoveries or passages with its previous public summary. A comparison
    replaces a routine report and its aside. Skip it on a pilot’s first
    visit. The summary cannot establish a lifetime visit count or prove
    that two scans targeted the same passage.
-   An empty log proves nothing about firsts. The arrival claim recorded
    at transfer survives publication out of order.

These thresholds are initial editorial choices. Changing them never
creates a new comment for uneventful transit.

## How to choose an entry

[LogLines](../../src/Helm/ShipLog/LogLines.php) supplies descriptions of
one outcome. [ProceduralNarrator](../../src/Helm/ShipLog/ProceduralNarrator.php)
chooses within that set. Every first recorded arrival appears in the
comment body, including on RSS. A passage that needed at least four
attempts or two power stops gets priority over a historical aside.
Keep a single power interruption in a long search. Prefer a successful
mining retry to a repeat survey. When a routine direct passage and survey
finds coincide, give both in the body so feed readers see them too.

Routine wording can repeat. Prefer a line absent from recent reports,
then the one seen least recently. Mask digits for the comparison.
When a recent entry already uses any of this voice’s observations about
other names, skip that aside. For a quiet log, allow two different
observations in recent history before skipping the aside. A new wording
option can now change how a captain sounds without making the captain
comment on the log more often.

Choose **Profile → Helm → Captain voice** to preview the same scan with
three attempts and two stops for power.

| Voice     | Preview                                                                         |
| --------- | ------------------------------------------------------------------------------- |
| Neutral   | Charted a passage in 3 attempts, with 2 stops for power.                        |
| Grump     | Three tries. Two stops for power. One line on the chart.                        |
| Hero      | Twice we had to stop for power. On the third try we put the passage on the map. |
| Scientist | Of 3 scans, 2 ended at the power limit. The last resolved the passage.          |

Shared prose stays in English. WordPress translates the profile labels,
instructions, summary counts and error messages. Stored reports keep
their original wording when a pilot changes voice or a reader changes locale.

## Reproduce the reading test

Run from the Helm checkout with Composer dependencies installed. The
PHP script uses the production narrator with synthetic facts. Only the
[original comparison](../../tests/Support/ShipLog/OriginalNarrator.php)
needs English translation stubs. The reader uses Python’s standard library.
Neither script starts WordPress or writes to a site.

```sh
work=$(mktemp -d)
for count in 1000 10000; do
    php bin/review-ship-logs.php "$count" > "$work/$count.jsonl"
    python3 bin/review-ship-logs.py "$work/$count" < "$work/$count.jsonl"
done
php bin/review-ship-logs.php 1000 3 24 | python3 bin/review-ship-logs.py "$work/small"
php bin/review-ship-logs.php 1000 1 72 | python3 bin/review-ship-logs.py "$work/solo"
php bin/review-ship-logs.php 1000 4 24 | python3 bin/review-ship-logs.py "$work/four"
php bin/review-ship-logs.php 100000 1000 1 > "$work/many.jsonl"
python3 bin/review-ship-logs.py "$work/many" < "$work/many.jsonl"
```

Arguments are comment count, fleet size and hours between simulated
stops across the fleet. The default seed is 1729 with 40 ships, one
hour between stops, eight busy systems and 88 less frequent stops.
Each ship has a separate pilot. A fifth of the fleet specializes in
route scanning. Routine transit earns no entry.

Read `star.txt` and `ship.txt` in order. The reader flags suspect claims,
formatting errors, repeated openings and repeated entries. Cluster files
show the most common wording with digits masked. `random.txt` samples
continuous runs. Compare the original generator on route visits only.

## A thousand pilots

We ran 100,000 comments with 1,000 pilot and ship pairs, 250 per voice,
using seed 1729. The comparison starts with the expanded wording from
the [earlier experiment](#wording-experiment). We saved each JSONL stream
outside Git and verified that every field except `text` matched by row.
The fixture rotates through ships, skipping uneventful transit. It tests
competition for space in the log. It cannot predict real traffic or costs.

The first clue came from seven pairs of consecutive repeats. All seven
ships returned to the same busy star after their own earlier entry had
fallen out of the star’s window. Excluding that star from the ship’s
history left a blind spot. Reading the ship’s last 36 public reports
across all stars fixed it without expanding the window for factual claims.

| 100,000 comments                                                 |     Before |  After |
| ---------------------------------------------------------------- | ---------: | -----: |
| Consecutive masked repeats by ship                               |          7 |      0 |
| Masked repeats in the previous 12 by ship                        |        981 |     37 |
| Masked repeats in the previous 12 at a star                      |          8 |      7 |
| Repeated three-word openings in the previous 12 by ship          |      1,795 |     89 |
| Repeated three-word openings in the previous 12 at a star        |        852 |     32 |
| Consecutive routine direct reports at a star                     |      2,533 |  2,288 |
| Long searches mentioning the single power stop and attempt count | 0 of 2,506 |  2,506 |
| Successful mining retries mentioned in prose                     | 591 of 877 |    877 |
| Routine direct passages also mentioning the visit’s discoveries  |   0 of 884 |    884 |
| First recorded arrivals in prose                                 |         96 |     96 |
| One sentence                                                     |     85,512 | 82,949 |
| Fleet-wide exact duplicates                                      |     97,558 | 97,552 |
| Fleet-wide masked duplicates                                     |     98,447 | 98,431 |

The reader counts an adjacent pair of routine direct reports when both
visits produced a single passage in one attempt, with no waypoints,
fewer than two misses, no retries or salvage, and neither story mentions
discoveries or compares reports. These English wording checks flag passages
for inspection. Read the counts alongside the facts in the histories.

| Entry | Before                                                                                                | After                                                                  |
| ----: | ----------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- |
|   817 | A new passage. Took us 5 tries to draw one line.                                                      | 5 tries for one passage. I can blame the power supply for one of them. |
|   906 | Plotted a new route with no stops along the way.                                                      | We charted a direct passage and logged 3 discoveries.                  |
|  2555 | Scanned again and added to the catalog.                                                               | Same deposit, different result. The repeat run yielded material.       |
|  5605 | Logged 2 discoveries during this visit. 22 other names since we last signed. So much for a quiet log. | Our last report here listed 3 discoveries. Add 2 more.                 |

Ship 689’s earlier entry at star 67, number 1689, actually reads
“This stop added 3 discoveries to our log.” Only 98 entries compared
the ship’s earlier work in the large run. Smaller fleets encounter their
own reports more often.

| Entries and pilots | Recent repeats by ship, before → after | At a star | Comparisons |
| ------------------ | -------------------------------------: | --------: | ----------: |
| 10,000 and 40      |                                 24 → 0 |     0 → 0 |          91 |
| 1,000 and 4        |                                  5 → 5 |     1 → 1 |          29 |
| 1,000 and 1        |                                  4 → 4 |     0 → 0 |          37 |

We sampled consecutive runs by ship and star, read repeated clusters
and checked unusual reports against their facts. The first revision
raised repeated openings at a star to 994. Several unrelated reports
began “Low power cut” or “Charted a route”. We rewrote those openings
and dropped an ambiguous reference to hauling material that sounded
like salvage. We kept the short routine lines even though “Charted a
direct passage.” still appears 1,209 times. A fleet-wide reader will
see familiar language much sooner than someone following one ship.

## Wording experiment

The baseline here is the English narrator with shared system history,
before expanding its wording. The reader also prints an `original` result
for a much earlier, route-only generator. That comparison has a different
denominator. Keep the JSONL files from each run outside the repository
and compare rows by number. The facts, order, publication times and
historical observations matched across all four fixtures in this experiment.

### Where repetition showed up

In 10,000 entries, three ordinary reports accounted for 536 of the 1,304
repeats in a star’s previous 12 entries. “Charted a direct passage.”
repeated 186 times in that window, “Mapped a direct route.” 180 times
and “New passage charted.” 170 times. Sometimes just one other report
separated two identical lines.

We expanded direct passages from three to twelve alternatives, salvage
from three to ten, and personal firsts and routine discoveries from three
to eight each. A first visit now refers to the pilot. Multiple surveys can
contribute to a visit’s discovery count. Crediting them all to one scan
overstates the evidence.

The seeded samples include runs of similar work. Here are five consecutive
entries from ship 10. Notice how the second one explains why that recovery
mattered.

| Entry | Before                                                    | After                                                                      |
| ----: | --------------------------------------------------------- | -------------------------------------------------------------------------- |
|  5599 | Salvage run successful.                                   | Salvage brought aboard.                                                    |
|  5636 | Recovered equipment on a later attempt at the same wreck. | An earlier salvage run came back empty. This one brought equipment aboard. |
|  5671 | Salvage run successful.                                   | We brought back salvage from this system.                                  |
|  5738 | 2 new discoveries on this survey.                         | We counted 2 new finds at this stop.                                       |
|  5770 | Salvage run successful.                                   | Transferred salvage to the ship.                                           |

### Which variations to keep

The first expansion let each new observation about other names appear
before the narrator ran out of variants. That raised such asides from
184 to 617. Several captains sounded like they were taking attendance.
Suppressing every kind of aside after one recent use brought that back
to 184 but reduced observations about long gaps from 170 to 107. A
32-day gap disappeared from one of the sampled runs. Allowing two
different gap observations brought the total back to 168.

Reading the 1,000 reports in ship and system order also exposed repeated
openings, including “A new find” and “Charted a passage”. Rewriting the
openings cut the large run’s recent opening repeats at a star from 263
to 77 in the last pass. We rejected “I’ve never visited this system
before” because tracking cannot establish a pilot’s entire past.

### Results

A duplicate is a copy after the first occurrence. Masking folds case and
replaces digits. The text excludes ship and star names. A recent repeat
means a masked entry already appeared in that ship’s or star’s previous
12 reports. Openings use the first three words. Phrases use five words
and count at most once per report.

| 10,000 reports                                         |                       Before |                      After |
| ------------------------------------------------------ | ---------------------------: | -------------------------: |
| Exact duplicates across the fleet                      |                        9,486 |                      9,303 |
| Masked duplicates across the fleet                     |                        9,673 |                      9,468 |
| Masked repeats within each ship’s full history, summed |                        7,948 |                      5,515 |
| Recent repeats for a ship                              |                        1,542 |                         24 |
| Recent repeats at a star                               |                        1,304 |                          0 |
| Recent opening repeats for a ship                      |                        2,224 |                        164 |
| Recent opening repeats at a star                       |                        1,878 |                         77 |
| Most frequent opening                                  |      charted a passage (698) |      charted a route (207) |
| Most frequent phrase                                   | survey turned up a new (375) | turned up a new find (179) |
| One sentence                                           |                        8,332 |                      8,390 |
| Gap observations                                       |                          170 |                        168 |
| Observations about other names                         |                          184 |                        184 |

| Sample                   | Recent ship repeats, before → after | Recent star repeats, before → after | First arrivals reported | Gap notes | Other names |
| ------------------------ | ----------------------------------: | ----------------------------------: | ----------------------: | --------: | ----------: |
| 1,000 entries, 40 ships  |                              94 → 1 |                              71 → 0 |                   95/95 |         4 |           1 |
| 10,000 entries, 40 ships |                          1,542 → 24 |                           1,304 → 0 |                   96/96 |       168 |         184 |
| 1,000 entries, 3 ships   |                             109 → 4 |                              80 → 0 |                   96/96 |        50 |          22 |
| 1,000 entries, 1 ship    |                             153 → 4 |                             108 → 0 |                   96/96 |        51 |           0 |

There were no consecutive masked duplicates in either version’s complete
ship or system histories. The large sample retained the power detail in
all 787 reports with repeated power interruptions. All 457 passages with
at least four attempts and fewer than two power stops retained the attempt
count. Within the 5,578 route entries alone, recent ship repeats fell
from 1,889 to 57. The original route-only generator had 3,555.

**Keep the expanded reports and the limits on asides.**
A global reader will still encounter familiar language. The final sample
contains 697 distinct messages and 532 after masking. Its most common
line, “Plotted a new route with no stops along the way.”, appears 135
times. The two recent histories are bounded and concurrent deliveries
can consult the same comments. Results from simulated traffic cannot
predict the exact mix of reports on a live site. Review real histories
before adding more wording.

See [departure logs](../ideas/public-star-pages.md#departure-logs) for
the publication and privacy rules.
