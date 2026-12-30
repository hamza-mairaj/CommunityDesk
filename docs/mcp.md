# MCP server for AI agents

Every help desk member can connect their own AI agent, such as Claude Code, Cursor, Codex, OpenCode or any client that speaks the [Model Context Protocol](https://modelcontextprotocol.io). The agent works on tickets as that member. It can search, read, reply to, update, create and merge tickets. It cannot manage members, teams, settings, email templates or custom fields. Those stay with people in the help desk.

## Connecting

1. In the help desk, click your name at the top right and choose **AI agent connection**.
2. Click **Create connection**. Copy the token. It is shown once and stored only as a hash.
3. Add the server to your AI agent.

Claude Code:

```
claude mcp add --transport http communitydesk https://example.com/wp-json/communitydesk/v1/mcp --header "Authorization: Bearer YOUR_TOKEN"
```

Clients with a JSON config:

```json
{
  "mcpServers": {
    "communitydesk": {
      "url": "https://example.com/wp-json/communitydesk/v1/mcp",
      "headers": { "Authorization": "Bearer YOUR_TOKEN" }
    }
  }
}
```

Codex, in `~/.codex/config.toml`, with the token in the environment variable `COMMUNITYDESK_TOKEN`:

```toml
[mcp_servers.communitydesk]
url = "https://example.com/wp-json/communitydesk/v1/mcp"
bearer_token_env_var = "COMMUNITYDESK_TOKEN"
```

OpenCode, in `opencode.jsonc`, with the same environment variable:

```json
{
  "mcp": {
    "servers": {
      "communitydesk": {
        "type": "remote",
        "url": "https://example.com/wp-json/communitydesk/v1/mcp",
        "oauth": false,
        "headers": { "Authorization": "Bearer {env:COMMUNITYDESK_TOKEN}" }
      }
    }
  }
}
```

Each member has one connection. Creating a new token replaces the old one, which stops working at once.

## Seeing and revoking connections

The **Team** screen has an **AI agent** column. It shows which client connected (from the name it sends when it starts), when it was last used, and a **Revoke** button. Help desk admins see every member, agents see only themselves. Members can also revoke their own connection from the connection dialog.

A connection is revoked automatically when the member is removed from the help desk. A member who loses the `cdesk_agent` capability can no longer use it either.

## Drafts before sending

A message to a customer takes two calls. This covers `reply_to_ticket` with any type other than `note`, and `create_ticket` with `as_agent`.

1. The first call sends and saves nothing. It returns `{ sent: false, draft, draft_code, next }`, where `next` tells the agent to show the draft and ask for approval.
2. The second call repeats the arguments with `draft_code`. The code fits only this member, this ticket and this exact message and status. Anything else returns a new draft.

The server cannot see whether a person approved. It makes sure a draft exists and instructs the agent to ask, and the client's own permission prompts add a second check. Changing a ticket to solved still sends the solved email without a draft.

## Labels on AI written messages

Replies, notes and history entries made through MCP are stored with the AI client name. The admin app shows them with an **AI agent** label, for example "AI agent · Claude Code 2.1". Customers do not see the label. Replies still carry the member's signature.

The name is in the `ai_client` field of each message in the REST API and the PHP API, `null` for messages written by people.

## Tools

| Tool | Does |
| --- | --- |
| `get_help_desk_info` | Current member, agents, teams, statuses, priorities, views, canned replies, custom fields and counts |
| `list_tickets` | Search and filter tickets, same options as `GET /tickets` |
| `get_ticket` | A ticket with its conversation as plain text, notes and history |
| `reply_to_ticket` | Draft a reply to the customer, send it with its `draft_code`, or add a private note. Optionally sets a status |
| `update_ticket` | Change status, priority, assignee, team, tags, folder and other fields |
| `create_ticket` | Open a ticket for a customer. With `as_agent` it is a draft first |
| `merge_tickets` | Merge one ticket into another |
| `api_request` | Ticket routes the other tools do not cover: `GET /counts`, `GET /activity`, `POST /tickets/bulk` and `DELETE /tickets/{id}`. Any other route is refused |

Tickets can be referenced by id or by their six character key.

### Adding tools

```php
add_filter( 'communitydesk_mcp_tools', function ( $tools ) {
	$tools[] = array(
		'name'        => 'myplugin_order_status',
		'description' => 'Look up a WooCommerce order by number.',
		'inputSchema' => array(
			'type'       => 'object',
			'properties' => array( 'order' => array( 'type' => 'integer' ) ),
			'required'   => array( 'order' ),
		),
		'handler'     => function ( $args ) {
			$order = wc_get_order( (int) $args['order'] );
			if ( ! $order ) {
				return new WP_Error( 'not_found', 'No such order.' );
			}
			return array( 'status' => $order->get_status(), 'total' => $order->get_total() );
		},
	);
	return $tools;
} );
```

The handler runs as the connected member. Return data to send it as JSON, or a `WP_Error` to report a failure the AI agent can read.

## Protocol details

* Endpoint `POST /wp-json/communitydesk/v1/mcp`, Streamable HTTP transport with JSON responses. It does not stream, so `GET` answers 405.
* Protocol versions `2025-11-25`, `2025-06-18`, `2025-03-26` and `2024-11-05`.
* Methods `initialize`, `ping`, `tools/list` and `tools/call`. Notifications get `202 Accepted`.
* Authentication is the bearer token only. OAuth is not supported yet, so connectors that require OAuth, such as custom connectors on claude.ai, cannot connect.
* A wrong or revoked token gets `401`.

## Hooks

| Hook | |
| --- | --- |
| `communitydesk_mcp_tools` (filter) | The tool list, see above |
| `communitydesk_mcp_connected` (action) | `$user_id`. A member created a connection |
| `communitydesk_mcp_revoked` (action) | `$user_id`. A connection was revoked |
