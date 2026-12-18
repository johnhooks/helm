# Connect an MCP client

You can ask an assistant to check your ship while the Bridge is closed.
The Model Context Protocol (MCP) gives the assistant a way to call Helm’s
tools. Ask the person running your game if they offer MCP and get the
server address from them. Check that your client supports HTTP with
Basic authentication.

## Give one client access

1. Sign in to WordPress as the pilot who owns the ship. Open **Profile**
   and find **Application Passwords**.
2. Enter a name you’ll recognize later, such as **Laptop copilot**, and
   choose **Add Application Password**. Copy the password now.
   WordPress shows it once.
3. Add an HTTP MCP server in your client. Enter the HTTPS address you
   received, choose **Basic** authentication and enter your WordPress
   username and the new Application Password in the credential fields.

**Use a client you trust.** The password carries your account’s WordPress
permissions. A client can issue real orders, including jumps. Keep the
password out of chat and use a separate one for each client.

## Check the connection

Ask the client to do one thing.

> List my ships in Helm. Tell me their names and IDs. Leave them where they are.

Look for the name you see on the Bridge. If you have several ships, use
the ID to tell your [autopilot](autopilot.md) which one to watch.

If you can’t find **Application Passwords**, ask the site owner whether
they’re available for your account. If the client connects but shows only
WordPress tools, ask it to discover the available Helm abilities and run
`helm/list-ships`.

## Disconnect a client

Stop any scheduled runs. Return to **Profile > Application Passwords**,
find the name you chose and select **Revoke**. Check **Timeline** for
orders the ship already received. They continue after you disconnect.
