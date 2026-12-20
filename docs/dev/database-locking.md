# Database locking for shared resources

Helm commits resource changes one checkpoint at a time. A scan may run for
hours. Its worker holds database locks only while claiming due work or applying
a checkpoint. Each transaction releases its locks at commit or rollback. The
time between checkpoints is available to other players.

## What each row protects

| Decision                               | Where to coordinate                                                                                                                   |
| -------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| Can this ship start an action?         | Lock its ship-state row and check `current_action_id`.                                                                                |
| May this worker apply this checkpoint? | Lock the existing action row and verify the worker's claim and the expected checkpoint against current state.                         |
| Has anyone generated this discovery?   | Lock the existing system node for first creation. Identify the shared deposit or wreck by the unique pair `(node_id, discovery_key)`. |
| How much ore is available?             | Lock the deposit row and read its current reserves.                                                                                   |
| Who gets this module?                  | Check the locked wreck and its ship state, then transfer the existing inventory item by ID with its expected owner and location.      |
| Will the award fit?                    | Every writer to a hold coordinates on the receiving ship-state row before calculating occupied volume and crediting inventory.        |

A ship's occupied action slot and a queue worker's `processing_at` claim are
stored facts that survive a commit. Two ships can each have a valid mining
action for the same deposit. The deposit row decides who gets the last unit.
The separate ship capability lock table is a gameplay proposal. [Ship action locking](ship-action-locking.md)

## Generating a resource once

Generate candidate identities and starting contents from the seed. When a scan
earns a finding, hold the system node lock while allocating the next index.
Insert a new deposit by its unique key. A duplicate leaves existing reserves
untouched. For a new wreck, insert its ship, initial equipment and discovery
mapping directly. A locking lookup for an absent key can block other systems
from creating wrecks. The inserts already lock the new rows.

Record the pilot's observation in the same transaction. A failed write rolls
back the index, object and observation together. The worker can retry the
checkpoint without creating a second ship or module. The unique key enforces
one shared identity across pilots.

List eligible targets without locking the candidate query. A locking join
can lock deposits in unrelated systems. Recheck the selected target under
lock. Grant knowledge with a single insert keyed by pilot, node and discovery.
Checking a missing observation with `FOR UPDATE` first can lock a gap shared
by unrelated pilots. If another operation took the last unit or already
granted the find, draw again from the remaining choices.

Each pilot owns their observation. Record the end of the powered checkpoint
as the discovery time, even when a worker catches up hours later. A later
update to the observation preserves its first discovery time. Mining checks
the known deposit under lock before charging the first cycle. Mining and
salvage check shared stock again when awarding cargo. Save the recovering
pilot's observation and the checkpoint's UTC deadline in the same transaction
as the shared stock change and cargo transfer. Reading system records never
queries shared stock.

Structural surveys read just the current planet and belt keys
without a lock. A checkpoint holds the system node lock and adds retained
work before awarding bodies. Only a successful first insert earns a
Timeline entry. If the snapshot missed another ship's insert, confirm
those duplicate keys in one current read and count them toward coverage.
An inexact match under the database collation must never earn a body.

At launch, compare positive locked survey work with the snapshot before
checking coverage. If they differ, or MariaDB rejects the stale work read
with error 1020, roll back and return HTTP 409 (`helm.system.survey_conflict`).
The Bridge refreshes the estimates and waits for confirmation. Never lock
all candidate keys to refresh coverage. Missing bodies can share an index
gap with another pilot's first discovery. During resolution the existing
worker retries a failed checkpoint with a fresh snapshot.

For a counter that may have no row yet, use one atomic insert-or-increment on
its unique key. For example, retained scan work is keyed by
`(user_id, node_id, focus)`. Insert the earned work or add it to the existing
value, then read the new total inside the transaction. Under InnoDB
`REPEATABLE READ`, a locking lookup for a missing row can lock an index gap.
Two pilots in different systems can lock the same gap and then deadlock when
both try to insert. [MariaDB InnoDB lock modes](https://mariadb.com/docs/server/server-usage/storage-engines/innodb/innodb-lock-modes)

## Consuming a resource once

The queue claims work in a short transaction. Read candidate IDs in deadline
order without locking the ready index. Moving pending actions to running
changes this index. Locking its ranges can deadlock workers claiming different
rows. Lock the candidates by primary key with `FOR UPDATE SKIP LOCKED` and
recheck eligibility. Read another page if a competing worker took some rows.

The worker then opens a separate
transaction for **one due checkpoint**. Use the following acquisition order for
existing rows shared across operations. Skip rows the operation does not need.

1. Lock the action row. Verify the claim still belongs to this worker, the
   action is active, and its persisted checkpoint matches the one being applied.
2. Lock participating ship-state rows in ascending ship ID. Recheck the acting
   ship's current action and location. For transfers involving two ships, both
   directions use the same ID order. If a wreck lookup supplied a ship ID before
   locking, verify the mapping again under lock.
3. Acquire the system node when generating shared objects, then update any
   retained scan work. Acquire existing deposit or wreck rows in stable
   `(node_id, discovery_key)` order. Ordinary mining needs only its target at
   this step. Lock affected inventory items in ID order and write observations
   after the shared resource changes.
4. Recheck availability and capacity using current data. Commit the resource
   change, cargo, observation, energy accounting, and action result or next
   checkpoint together. A failed database read must abort the transaction.
   Deliver external notifications after commit. [Broadcasting](broadcasting.md)

This order applies to cancellation, failure cleanup, and other writers touching
the same rows. Submission has no existing action row to acquire. It locks the
ship, checks the slot, and creates its new action in that transaction. When
reviewing a path, count locks taken by writes and joins as well as explicit
`FOR UPDATE` reads. Keep candidate calculation and network calls outside the
locked section wherever possible.

For example, if two miners request ten units and five remain, the first miner
whose award fits commits five units of depletion and five units of cargo. The
second reads zero after acquiring the deposit lock. For salvage, two successful
claims on a wreck can transfer different components, but a given inventory ID
can change hands only once from that wreck. [Discovery prototype](system-discovery-prototype.md)

## Deadlocks and retries

The outer checkpoint transaction owns retries. Preserve the database error code
when a repository reports a failed operation. On an InnoDB deadlock (1213), the
database rolls back the victim transaction. On a lock wait timeout (1205), roll
back the entire checkpoint explicitly because the default timeout behavior can
leave earlier statements in the transaction intact. Start each attempt in a
fresh transaction and rebuild its state. A nested savepoint cannot restart a
transaction that InnoDB has already rolled back. [MariaDB InnoDB system variables](https://mariadb.com/docs/server/server-usage/storage-engines/innodb/innodb-system-variables)

When lock contention interrupts an active action, keep the same checkpoint
pending. The worker can determine availability once it acquires the target lock
on retry. If ore or equipment remains and the action is still eligible, finish
that checkpoint. If another pilot has since exhausted the deposit or stripped
the wreck, record the normal exhausted-target outcome. Earlier awards stand.
Retrying a prepaid cycle preserves its original due time and charge.

On contention, the processor releases its claim and sets a separate retry
time. Consecutive technical failures delay the next attempt by 1, 2 and 5
minutes. On the fourth failure the worker first commits the exhausted attempt
count under the action lock, keeping its lease. A separate transaction locks
the action and then the ship, records a generic error, retains completed
progress and releases only the slot still owned by that action. If the ship
is busy, the worker retries cleanup after one minute. If the worker exits,
the next owner resumes cleanup after the lease expires. Neither path can
run the gameplay checkpoint again.
The underlying exception stays in the server log. A successful checkpoint
clears the retry count. An unreadable row requires separate operator repair.

A worker that has lost its claim must leave the replacement worker's claim and
ship slot alone. Apply the same ownership check before releasing a claim or
marking an action failed. Log the action ID, checkpoint, target, database error
code, and attempt so recurring contention can be traced to a query.

## Implementation and verification

Scan checkpoints increment retained work atomically. The regression tests
overlap first inserts for different pilots and systems on independent database
connections under `REPEATABLE READ`. Separate queue tests inject errors 1213
and 1205 after the work increment and verify rollback, followed by exactly one
work credit and power charge. [System scan tests](../../tests/Wpunit/Discovery/Systems/SystemActionsTest.php)

Claim release checks the worker's original claim timestamp. Resolution and
failure cleanup both lock the action before its ship. A worker whose claim
has been replaced exits before requesting the ship lock. The regression
tests check [lock order](../../tests/Wpunit/ShipLink/ActionResolverTest.php)
and [a reclaimed mining checkpoint](../../tests/Wpunit/Discovery/Systems/SystemActionsTest.php).

Verify concurrency with two independent database connections and deliberate
overlap. Check simultaneous first discoveries, first scan-work inserts in
different systems, the last ore units, the last module, and a worker resuming
after its claim was replaced. Verify that both pilots found the same shared object,
each module transferred once, and ore removed equals cargo awarded and quantity
recorded. Inject a failure between depletion and credit and verify rollback
preserves earlier completed cycles. Hold a target lock across a due checkpoint,
then release it with ore remaining. Verify that the pending checkpoint awards
cargo once and incurs only its original cycle charge. Repeat with the target
exhausted before retry and verify that the action awards zero additional cargo.
[Existing multiplayer checks](system-discovery-e2e-review.md)
