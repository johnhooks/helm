# Build an autopilot

Start with a route watch. You choose a star and start a scan on the Bridge. Your
autopilot checks the ship and tells you when it knows a way there. You decide when
to leave.

You can use a script or an assistant that supports scheduled runs.
[Connect your client](connect-a-client.md) first. Helm runs orders you’ve already
given. Your script or assistant needs to wake up on its own to check the result. If
it uses a paid model, each check can cost money.

## Try one check

Use your ship’s name and the star you picked. If your client lets you choose tools,
enable only the four read-only tools below for this trip.

> Check Peregrine’s scan toward Proxima Centauri. If I have a route, tell me the
> stops. Otherwise tell me what the ship is doing and when to check again. Don’t
> start or stop anything.

Compare the answer with **Timeline** before scheduling another check.

## Write the check yourself

These are the tool names on the dedicated Helm MCP server. If your client uses
WordPress abilities, use a slash in place of the first hyphen, as in
`helm/list-ships`.

1. Call `helm-list-ships` and save the `ship_id` of the ship you chose.
2. Call `helm-inspect-ship` with that ID. If `state.current_action_id` is empty,
   stop here. The pilot can [start a route scan](chart-a-route.md) on the Bridge.
3. Pass `state.current_action_id` to `helm-get-action` as `action_id`. If this isn’t
   the scan you chose, stop here. Save the action ID, the scan’s
   `params.target_node_id` and the ship’s starting `state.node_id`.
4. Call `helm-plan-route` with `ship_id` and `target_node_id`. If `reachable` is
   true, report the `legs` and stop checking. A known path can include several
   stops. Check the ship’s power and range before you [make a jump](make-a-jump.md).
5. If the scan is `pending` or `running`, schedule the next check after
   `deferred_until`. That’s the next checkpoint. The scan may take several. If
   there’s no time listed or it’s already passed, wait a minute.

On later checks, look up the saved action ID even if the ship is now idle. If the
ship moved or took another job, report what changed and stop. Otherwise check the
route again. A scan can finish without reaching the target. In that case, report the
last result and stop.

## Let it start one scan

When you’re ready to spend power, give the autopilot one target and permission to
start one scan. Use `helm-list-scan-targets` with your `ship_id` to find the star’s
`node_id`. Check the ship is idle and still at the expected system. Pass the ship
ID, target and starting system to `helm-scan-route`. For example, ship 42 at system
7 would scan toward system 9 with these arguments.

```json
{ "ship_id": 42, "source_node_id": 7, "target_node_id": 9 }
```

Save the returned `id` as the action ID and follow the same checks. **If the request
times out, check the ship before sending another order.** Look at its current action
and recent history with `helm-list-actions`. If you can’t tell whether the scan
started, leave the decision to the pilot.

## Check a system search

Give your assistant the [system search guide](search-a-system.md) and ask it to
compare saved work with new finds. For example, try this read-only request.

> Check my ship and its latest system scan. What have I found here? How much wreck
> hunting have I done in this system, and how fast am I searching? Leave my orders
> alone.

Use `helm-system-discoveries` with the ship ID at its current location. Under
`scans.system`, `salvage_work` and `resource_work` measure work saved here in
standard search hours. The corresponding `salvage_rate` and `resource_rate` show how
fast the ship earns that work. These figures don’t tell you the exact time of the
next find. Check `helm-get-action` for the order’s actual discoveries.

If you authorize a search, `helm-survey-system` needs `focus` set to `system` to
find ore and wrecks. The default `survey` charts planets and belts.
