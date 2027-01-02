# REST API

Base URL: `https://example.com/wp-json/communitydesk/v1`

There are two groups of routes:

* **Help desk routes** for agents and admins. The admin app uses them, and so can your integrations.
* **Public routes** under `/public` for the support page. They are open to visitors and protected by the ticket's secret token.

Errors use the standard WordPress format, with a `code`, a `message` you can show and an HTTP status:

```json
{ "code": "communitydesk_email", "message": "Please enter a valid email address.", "data": { "status": 400 } }
```

## Authentication

| Caller | How |
| --- | --- |
| JavaScript in wp-admin | Cookie and the `X-WP-Nonce` header. Inside the help desk, `window.communitydesk.api()` does this for you |
| Other apps and servers | An [Application Password](https://make.wordpress.org/core/2020/11/05/application-passwords-integration-guide/) of a help desk member, sent with Basic auth |

```bash
curl -u "sam:abcd efgh ijkl mnop qrst uvwx" \
  https://example.com/wp-json/communitydesk/v1/tickets?view=all
```

Routes marked **agent** need the `cdesk_agent` capability. Routes marked **admin** need `cdesk_admin`.

To add routes of your own, register them in your own namespace and reuse the capabilities:

```php
add_action( 'rest_api_init', function () {
	register_rest_route( 'myaddon/v1', '/stats', array(
		'methods'             => 'GET',
		'permission_callback' => function () {
			return communitydesk_is_agent();
		},
		'callback'            => function () {
			return array( 'open' => count( communitydesk_get_tickets( array( 'status' => 'open', 'limit' => 100 ) ) ) );
		},
	) );
} );
```

---

## Tickets

### `GET /tickets` (agent)

Lists tickets.

| Parameter | | |
| --- | --- | --- |
| `view` | string | `all`, `handle` (tickets to handle), `mine`, `status:{status}`, `folder:{folder}` or `view:{saved view id}`. Default `all` |
| `filters` | string | JSON list of `{ "field": "...", "value": "..." }`, see below |
| `search` | string | Searches subject, requester and messages |
| `page` | int | Default 1 |
| `per_page` | int | At most 100 |
| `order` | string | `desc` (default) or `asc` by last message, or `priority` for the highest priority first |

Filter fields and values:

| Field | Value |
| --- | --- |
| `agent` | User id, `me` or `none` |
| `assignment` | `assigned` or `unassigned` |
| `attachments` | `yes` or `no` |
| `created`, `last_activity`, `last_message` | Number of days ago |
| `followers` | User id or `me` |
| `language`, `priority`, `status`, `team`, `tag` | Exact value |
| `rating` | `good`, `bad` or `none` |

Response:

```json
{ "total": 12, "page": 1, "per_page": 25, "tickets": [ { "id": 42, "key": "X8BVXN", "...": "..." } ], "ids": [ 42, 41 ] }
```

Each ticket has the same shape as in the [PHP API](php-api.md).

### `POST /tickets` (agent)

Creates a ticket. Send JSON, or multipart form data when you attach files as `attachments[]`.

| Parameter | |
| --- | --- |
| `email`, `subject` | Required |
| `name`, `message`, `priority`, `status`, `agent_id`, `team_id`, `custom_fields` | Optional |
| `as_agent` | `true` to write the first message as the current agent and email it to the requester, like an outbound ticket |

Returns the ticket.

### `GET /tickets/{id}` (agent)

```json
{ "ticket": { }, "messages": [ ], "requester_tickets": [ ], "similar": [ ] }
```

### `POST /tickets/{id}` (agent)

Updates a ticket. Send JSON with any of the keys listed in [`communitydesk_update_ticket()`](php-api.md#communitydesk_update_ticket). Returns the same shape as `GET /tickets/{id}`.

```bash
curl -u "$AUTH" -H "Content-Type: application/json" \
  -d '{"status":"solved","tags":["billing"]}' \
  https://example.com/wp-json/communitydesk/v1/tickets/42
```

### `DELETE /tickets/{id}` (agent)

Deletes a ticket for good. Only tickets in the trash or spam can be deleted.

### `POST /tickets/{id}/messages` (agent)

Adds an agent reply or private note. Multipart form data when you attach files.

| Parameter | |
| --- | --- |
| `body` | HTML |
| `type` | `agent` (default) or `note` |
| `status` | Status to set afterwards |
| `attachments[]` | Files |

Returns the same shape as `GET /tickets/{id}`.

### `POST /tickets/{id}/merge` (agent)

Merges this ticket into the ticket `target`. This ticket moves to the trash.

| Parameter | |
| --- | --- |
| `target` | Id of the ticket to keep |

### `POST /tickets/bulk` (agent)

| Parameter | |
| --- | --- |
| `ids` | Up to 200 ticket ids |
| `action` | `status`, `folder`, `agent`, `priority` or `delete` |
| `value` | The new value. For `agent`, a user id or `me` |

### `POST /uploads` (agent)

Uploads files sent as `attachments[]` and returns `[ { "name", "url", "size" } ]`. Used for images in the editor.

### `GET /counts` (agent)

Ticket counts for every sidebar view.

### `GET /users` (agent)

Finds WordPress users for the requester of a new ticket. `search` needs at least two letters and looks in user name, display name and email. Returns up to 8 users as `[ { "name", "email" } ]`. Not available to AI agents.

### `GET /bootstrap` (agent)

Everything the admin app needs at start: current member, agents, teams, views, statuses, priorities, counts and branding. Admins also get settings. Extend it with `communitydesk_admin_bootstrap`.

### `POST /views` (agent)

Saves the list of saved views: `views` is a list of `{ id, name, base, order, filters }`. `base` is the view the filters are added to: `all` (default), `handle`, `mine`, `status:{status}` or `folder:{folder}`. `order` is the same as in `GET /tickets`.

### `GET /activity` (agent)

What changed since the admin app last looked, for live updates. Pass `since`, the `marker` from the previous call. Without `since`, or when nothing changed, it returns only `{ marker }`. Otherwise it also returns `changed` (ids of tickets with any new message or event), fresh `counts` and `events`, up to 10 new customer messages as `{ type, ticket_id, key, subject, author }` where `type` is `ticket` for a new ticket or `reply`.

The admin app checks every 30 seconds while visible and every 2 minutes while hidden. A hidden tab stops after an hour and checks again once shown. It stops after 3 errors or an expired login.

### Your own settings (agent)

| Route | |
| --- | --- |
| `GET /me` | `{ public_name, signature, profile_url }`. `public_name` is the name customers see, empty when the WordPress display name is used. `signature` is HTML |
| `POST /me` | `public_name`: plain text, empty to use the display name. `signature`: plain text or HTML, empty to remove. It is added below the member's replies to customers, never to notes. Only the given fields change |
| `GET /me/mcp` | `{ url, connection }`. `connection` is `null` or `{ hint, client, created, last_used }` |
| `POST /me/mcp` | Creates or replaces the member's AI agent connection. The response is the only place `token` appears |
| `DELETE /me/mcp` | Revokes it |

The MCP endpoint itself, `POST /mcp`, is described in [mcp.md](mcp.md).

### Messages

Each message has `id`, `type` (`customer`, `agent`, `note`, `auto` or `event`), `author_id`, `author_name`, `author_email`, `body`, `attachments`, `ai_client` and `created_at`. `ai_client` names the AI agent that wrote it through MCP, `null` otherwise.

---

## Configuration (admin)

| Route | Body |
| --- | --- |
| `POST /settings` | `settings`: object of [setting keys](php-api.md#team-and-settings) |
| `POST /teams` | `teams`: list of `{ id, name, email, members }` |
| `GET /members` | Agents and teams. Each agent includes `mcp`, the AI agent connection summary or `null` |
| `POST /members` | `email`, `name`, `role` (`agent` or `admin`), `teams`, `auto_assign` |
| `POST /members/{id}` | Any of `role`, `teams`, `auto_assign`. Only the given fields change |
| `DELETE /members/{id}` | Removes help desk access, revokes their AI agent connection and unassigns their tickets. The WordPress user is kept |
| `DELETE /members/{id}/mcp` | Revokes a member's AI agent connection. Returns agents and teams |
| `POST /canned` | `canned`: list of `{ id, title, body }` |
| `POST /custom-fields` | `fields`: list of `{ key, label, type, options, on_form, required }` |
| `GET /emails` | Templates. `placeholders` lists the ones that have a value in that template |
| `POST /emails/{key}` | `enabled`, `subject`, `body` |
| `POST /emails/{key}/preview` | `subject`, `body`. Returns the rendered email |
| `POST /emails/{key}/test` | `subject`, `body`. Sends a test to the current user |

---

### Email to ticket

| Route | Who | |
| --- | --- | --- |
| `GET /mailbox` | Admin | The connected mailbox, its last check and error. Never the password |
| `POST /mailbox` | Admin | `provider` (`zoho_pro`, `zoho`, `gmail`, `custom`), `host` for custom, `address`, `username`, `password`, `new_tickets`. Tests the mailbox and saves it when it works. Send only `new_tickets` or only `password` to change that |
| `POST /mailbox/check` | Admin | Checks for new emails now |
| `DELETE /mailbox` | Admin | Disconnects the mailbox and forgets the password |
| `POST /messages/{id}/approve` | Agent | Adds an email that waits for approval to its ticket. Returns the ticket |
| `DELETE /messages/{id}` | Agent | Deletes an email that waits for approval. Other messages cannot be deleted |

Messages have `via_email` (true when received by email) and `quoted` (the older conversation that was cut from the reply). An email that waits for approval has the type `held`. These routes are not available to AI agents.

## Public routes

Used by the support page. They need no login. Every ticket route checks `token`, the secret from the ticket's private link, so keep it out of logs and URLs you share.

All public routes take form data. The honeypot field `cdesk_website` must be empty. Creating tickets, replying, rating and asking for ticket links share a limit of 10 requests per hour per visitor. An IPv6 /64 network counts as one visitor.

| Route | Parameters | |
| --- | --- | --- |
| `POST /public/tickets` | `name`, `email`, `subject`, `message`, `custom_fields[key]`, `attachments[]` | Creates a ticket. Returns `{ ok, key }`. The private link is only sent by email, because the form does not prove who owns the address. Extend it with `communitydesk_portal_ticket_data` |
| `POST /public/tickets/{key}/reply` | `token`, `message`, `attachments[]` | Adds a customer reply |
| `POST /public/tickets/{key}/solve` | `token` | The requester marks the ticket solved |
| `POST /public/tickets/{key}/updates` | `token`, `last` (id of the newest message on the page) | Checks for new replies. Returns `{ changed, last, status }`, plus `html` of the conversation only when something changed. The ticket page calls it once a minute while it is open and visible, and stops after 30 quiet minutes or repeated errors |
| `POST /public/tickets/{key}/rate` | `token`, `rating` (`good` or `bad`) | Rates the support. The page offers it once a ticket is solved |
| `POST /public/access` | `email` | Emails the private links of that person's tickets. Always answers `{ ok: true }` so it cannot reveal who has tickets |

Customer attachments follow the Customer attachments settings: on or off, allowed types (`portal_file_types`), files per message (`portal_max_files`) and size (`portal_max_mb`). Agents use `max_upload_mb` and the default types.

`message` on public routes is plain text, it is converted to HTML on the server.
