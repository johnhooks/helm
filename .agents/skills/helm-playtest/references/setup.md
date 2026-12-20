# Agent pilots

Use `$helm-playtest` to find out what a player can figure out from the live game.
Each pilot has a goal, preferences and a question to answer. The pilot chooses where
to go, what to risk and when to stop. There is no common homeward leg.

| Pilot                          | What draws them in | What to look for                                          |
| ------------------------------ | ------------------ | --------------------------------------------------------- |
| [Kestrel](pilots/kestrel.md)   | New routes         | Does a new connection invite travel?                      |
| [Meridian](pilots/meridian.md) | A profitable haul  | When does the next deposit stop being worth it?           |
| [Sable](pilots/sable.md)       | An unusual refit   | Can a pilot see the value of a recovered part?            |
| [Caldera](pilots/caldera.md)   | Field research     | Do observations make systems feel different?              |
| [Zenith](pilots/zenith.md)     | Distance traveled  | Does progress justify trying again after a power failure? |

Add a Markdown file in `pilots/` using a lowercase slug. Its filename supplies the
pilot ID for seeding. Give the pilot a motive, a tradeoff and an outcome you can
check. Keep target IDs, optimal strategies and test expectations out of the profile.

## Prepare the local Origin

Use an initialized local site with products, stars, a running ship worker and the
[Helm MCP server](../../../../docs/dev/abilities.md#local-mcp-server-lando) enabled.
Run the following from the WordPress environment with the paths for that
installation. The first argument to the seeder is a private, ignored directory
outside the web root. In a container, use a mounted directory the MCP client can
also read.

```sh
skill=wp-content/plugins/helm/.agents/skills/helm-playtest
wp eval-file "$skill/scripts/seed.php" /private/agentic kestrel sable
wp helm clock status
```

Omit pilot names to seed the roster. Each `pilot-<slug>` subscriber gets one starter
ship at Sol through `wp helm ship create`. Repeating the command preserves progress
and reuses each valid application password. The seeder refuses unrelated accounts.
Revoke the named password in the WordPress profile when retiring a pilot. Removing
the file alone leaves that password active.

## Connect one pilot

Use a separate connection per pilot. The included Node client speaks to the local
WordPress MCP Adapter. From the Helm checkout, set the host path to that pilot's
file. Never print the file or include it in a report.

```sh
export NODE_EXTRA_CA_CERTS="$HOME/.lando/certs/LandoCA.crt"
client=.agents/skills/helm-playtest/scripts/mcp.mjs
connection=/path/to/private/agentic/kestrel/connection.json
node "$client" "$connection" tools/list
node "$client" "$connection" tools/list helm-inspect-ship
node "$client" "$connection" helm-list-ships
```

Pass a single JSON object after the tool name for calls with arguments. Use the ship
ID returned by the current account. The client performs one request for the selected
tool. It never picks a move or retries an order.
