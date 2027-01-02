# CommunityDesk: free open source help desk plugin for WordPress with AI agents MCP support

[![WordPress.org plugin page](https://img.shields.io/badge/WordPress.org-plugin%20page-21759b?logo=wordpress&logoColor=white)](https://wordpress.org/plugins/communitydesk/)
![Version 1.4.0](https://img.shields.io/badge/version-1.4.0-2563eb)
![WordPress 6.0+](https://img.shields.io/badge/WordPress-6.0%2B-21759b)
![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4)
![License GPLv2 or later](https://img.shields.io/badge/license-GPLv2%2B-16a34a)
![Price free](https://img.shields.io/badge/price-free%20forever-16a34a)

CommunityDesk is a support ticket system that runs inside your own WordPress site. Customers open and follow tickets on a support page. Your team answers them in a fast app in wp-admin. Every ticket, message and file stays in your WordPress database and uploads folder.

**[Get it on WordPress.org](https://wordpress.org/plugins/communitydesk/)** or install it from your dashboard: Plugins, Add New, search for CommunityDesk.

**It is completely free.** There is no pro version, no paid add-on and no upsell, now or later. CommunityDesk is a gift to the WordPress community, released under the GPL so anyone can use it, change it and build on it.

![CommunityDesk ticket list in the WordPress admin](docs/screenshots/ticket-list.png)

## Answer tickets from your AI agent

You no longer have to switch to the WordPress admin to answer a ticket. Connect the AI agent you already use, such as Claude Code, Cursor, Codex or OpenCode, and work on tickets from there. Ask it to list what needs an answer, sum up a long conversation or write a reply.

**You approve before anything is sent.** When your AI agent writes a reply, CommunityDesk does not send it. It gives back a draft, and the agent is told to show it to you. Once you confirm, that exact text is sent to the customer. If the text changes, it becomes a new draft. [Connect your AI agent](#connect-your-ai-agent-with-mcp).

## Contents

* [Answer tickets from your AI agent](#answer-tickets-from-your-ai-agent)
* [Who it is for](#who-it-is-for)
* [Features](#features)
* [Screenshots](#screenshots)
* [Installation](#installation)
* [Connect your AI agent with MCP](#connect-your-ai-agent-with-mcp)
* [For developers](#for-developers)
* [Security](#security)
* [Limitations](#limitations)
* [Contributing](#contributing)
* [Changelog](#changelog)
* [License](#license)

## Who it is for

* **Site owners and small teams** who want a help desk and ticketing system without a monthly bill or a separate login.
* **Agencies and freelancers** who run support for clients and want to white label it with the client's logo, colors and names.
* **Developers** who want a help desk they can extend with hooks, a PHP API, a REST API and JavaScript hooks, much like WordPress itself.

If you have been looking at hosted help desks such as Zendesk, Freshdesk or Help Scout, CommunityDesk covers the core of what a small team uses day to day, on your own server.

## Features

### Customer portal

* One shortcode, `[communitydesk]`, gives customers a support page to open tickets, read answers and reply.
* Visitors do not need an account. Each ticket gets a private link sent by email, and **Find my tickets** emails the links again if they are lost.
* Logged in customers see all their tickets, with Active, Resolved and All tabs and a search box.
* Drag and drop file attachments. You choose the allowed file types, the number of files per message and the size limit.
* The open ticket page checks for new answers once a minute while it is visible, then stops after 30 quiet minutes.
* Customers can mark a ticket solved and rate the support they received.
* Custom fields on the form, for example an order number or a plan, with required fields.
* Shortcode options: `view="new"`, `view="tickets"` or `view="find"` to choose the first screen, and `nav="no"` to hide the tabs.

### Email to ticket

* Connect a mailbox, such as tickets@example.com, and customers answer by replying to the email, also known as email piping. Works with Zoho Mail, Gmail and any provider with IMAP and a password.
* New emails can open a ticket. This is optional.
* The older conversation is cut from the reply, and agents can still show it. Attachments follow the rules for customers.
* A reply is added right away only when it carries a secret of the ticket and comes from someone on the ticket. Otherwise it waits until an agent approves it.
* Out of office replies, newsletters and bounces are ignored.
* The mailbox is only read. Nothing in it is changed or deleted.

Setup for Zoho Mail, Gmail and others, and help with problems: [docs/email-to-ticket.md](docs/email-to-ticket.md).

### Ticket management

* Open tickets for customers yourself, for example after a phone call, and send the first message as your reply. Pick an existing WordPress user or type a name and email.
* A red number in the WordPress menu shows how many tickets wait for you, on every admin page.
* Ticket list with views: tickets to handle, my open tickets, every status, and the Archive, Spam and Trash folders.
* Filters by agent, status, priority, team, tag, language, rating, attachments and dates. Save any combination with its sort order as a named view that the whole team can use.
* Priority by user role, so tickets from VIP customers or members start higher, and a Priority first sort.
* Search across subjects, requesters and message text.
* Bulk actions to change status, assignee or priority, or move tickets between folders.
* Statuses Open, Pending, On hold, Solved and Closed. A customer reply reopens a solved ticket.
* Priorities, tags, followers, CC, custom fields and a full history of every change.
* Merge duplicate tickets, see other tickets from the same customer and find similar ones.
* Change the requester of a ticket. The old private link stops working.
* Step through the list with previous and next buttons on the ticket screen.

### Replies

* Rich text editor with images, links, lists and code.
* Private notes for the team, shown in a different color.
* Canned replies with placeholders: `{requester_name}`, `{requester_email}`, `{ticket_id}`, `{ticket_subject}` and `{agent_name}`. Type `#` in the reply box to insert one.
* A personal signature for every team member, added to replies and never to notes.
* Every team member can choose the name customers see, separate from their WordPress name.
* Drop a file on the reply box to attach it. Press Ctrl and Enter, or Cmd and Enter, to send.
* Set the ticket status in the same click as sending the reply.

### Team

* Two roles. **Agents** work on tickets. **Admins** also manage the team, templates and settings. Giving someone a help desk role does not change their WordPress role.
* Teams. New ticket emails go to the members of the ticket's team.
* Assignees and followers get an email about customer replies and private notes.
* Round robin auto assign shares new tickets in turn between the members who have it on.

### Email templates

* Eight editable templates: new ticket confirmation, agent reply, ticket solved, ticket links, new ticket notification, customer reply notification, ticket assigned and private note.
* Turn each one on or off, edit the subject and body, preview it and send yourself a test.
* Placeholders for ticket, customer, agent and link details. Every template lists the ones that work in it.
* Set the sender name and address in Settings.

### Live updates

* The admin checks for new tickets and replies every 30 seconds while it is visible. A notice and a count in the browser tab appear, and the list or the open ticket refreshes on its own.
* Checks slow down while the tab is hidden and stop after an hour, so an idle tab does not keep loading your server.

### AI agents over MCP

* A built in [Model Context Protocol](https://modelcontextprotocol.io) server lets each team member connect their own AI agent, such as Claude Code, Cursor, Codex or OpenCode.
* The agent works on tickets as that member. It can search, read, reply to, update, create and merge tickets. It cannot manage members, teams or settings.
* Replies to customers are drafts first and go out after you confirm them. Private notes are saved right away.
* Each member creates and revokes their own connection. Admins see every connection on the Team screen, with the client name and when it was last used, and can revoke it there.
* Messages written through MCP carry an **AI agent** label in the admin. Customers do not see it.

### White label branding

* Your own logo, accent color, product name, admin menu label and icon, and email footer.
* Optionally show the logo on the support page and in emails.
* Site administrators can rename the plugin in the plugins list and hide its author.

### Built in guide

* A **Docs** screen inside the help desk explains every feature, with a search box. Agents see the topics for their daily work. Admins also see setup topics.
* A **Shortcodes** screen lists every shortcode variant with a copy button.

### Works on phones

* The admin app and the support page adapt to phones and tablets. On small screens, views and search open from a side panel and tickets show as cards.

## Screenshots

**Ticket view** with the conversation, history and details sidebar.

![Ticket view with conversation and details sidebar](docs/screenshots/ticket-view.png)

**Team** with roles, teams, auto assign and AI agent connections.

![Team members with roles and AI agent connections](docs/screenshots/team.png)

**Email templates** with placeholders, preview and test emails.

![Editable email templates](docs/screenshots/email-templates.png)

**Settings** for customer attachments, tickets and branding.

![Settings for attachments and branding](docs/screenshots/settings.png)

**AI agent connection** for each team member.

![AI agent connection dialog](docs/screenshots/ai-agent.png)

**Docs** inside the help desk.

![Built in user guide](docs/screenshots/docs.png)

**Support page** for customers: the new ticket form and a ticket opened from its private link.

<p>
<img src="docs/screenshots/portal-new-ticket.png" alt="Customer portal new ticket form" width="49%">
<img src="docs/screenshots/portal-ticket.png" alt="Customer portal ticket conversation" width="49%">
</p>

**On a phone**, the ticket list and a ticket.

<img src="docs/screenshots/mobile.png" alt="CommunityDesk help desk on a phone, showing the ticket list and a ticket" width="640">

## Installation

**From WordPress.org (recommended).** In your admin go to Plugins, Add New, search for CommunityDesk, then Install Now and Activate. Or download it from the [plugin page](https://wordpress.org/plugins/communitydesk/). The listing has the same code as this repository.

**From GitHub** (for the latest development version):

1. Download this repository, or clone it with `git clone https://github.com/hamza-mairaj/CommunityDesk.git`.
2. Copy the `communitydesk` folder into `wp-content/plugins` on your site. To upload it in wp-admin instead, zip the `communitydesk` folder and use **Plugins, Add New, Upload Plugin**.
3. Activate **CommunityDesk**. It creates a page called Support with the `[communitydesk]` shortcode, and gives every site administrator the Admin role in the help desk.
4. Open **Tickets** in the admin menu. Under **Settings**, set the sender name and email, and check the support page. Under **Team**, add the people who answer tickets.

Requirements: WordPress 6.0 or newer, PHP 7.4 or newer, and working outgoing email. An SMTP plugin is a good idea on most hosts.

## Connect your AI agent with MCP

1. In the help desk, click your name at the top right and choose **AI agent connection**.
2. Click **Create connection** and copy the token. It is shown once and stored only as a hash.
3. Add the server to your AI agent. For Claude Code:

```bash
claude mcp add --transport http communitydesk https://example.com/wp-json/communitydesk/v1/mcp --header "Authorization: Bearer YOUR_TOKEN"
```

Clients with a JSON config use:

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

Tools: `get_help_desk_info`, `list_tickets`, `get_ticket`, `reply_to_ticket`, `update_ticket`, `create_ticket`, `merge_tickets` and `api_request`. Add your own with the `communitydesk_mcp_tools` filter. Full details in [docs/mcp.md](docs/mcp.md).

## For developers

CommunityDesk is built to be extended from your own plugin, without editing its code. Hooks and functions use the `communitydesk_` prefix, JavaScript hooks use `communitydesk.` and the REST API lives at `communitydesk/v1`. Start with the [developer documentation](docs/README.md) and the tested [example add-on](docs/examples/communitydesk-example-addon), which adds a form field, an email placeholder, a sidebar section and a whole admin screen.

```php
add_action( 'communitydesk_loaded', function () {
	add_action( 'communitydesk_ticket_created', function ( $ticket ) {
		error_log( 'New ticket ' . $ticket->ticket_key . ' from ' . $ticket->requester_email );
	} );
} );
```

### PHP actions

| Hook | Fires when |
| --- | --- |
| `communitydesk_loaded` | The plugin has loaded. Register your hooks here |
| `communitydesk_ticket_created` | A ticket is created |
| `communitydesk_ticket_updated` | Ticket fields change |
| `communitydesk_ticket_status_changed` | The status changes |
| `communitydesk_ticket_assigned` | The assignee changes |
| `communitydesk_ticket_moved` | A ticket moves to another folder |
| `communitydesk_ticket_rated` | A customer rates the support |
| `communitydesk_tickets_merged` | Two tickets are merged |
| `communitydesk_before_delete_ticket` | Right before a ticket is deleted for good |
| `communitydesk_ticket_deleted` | After a ticket is deleted |
| `communitydesk_reply_added` | A reply or note is added |
| `communitydesk_message_inserted` | Any message row is stored, including history events |
| `communitydesk_member_added` | A team member is added |
| `communitydesk_member_removed` | A team member is removed |
| `communitydesk_email_sent` | An email is sent |
| `communitydesk_mcp_connected` | A member creates an AI agent connection |
| `communitydesk_mcp_revoked` | An AI agent connection is revoked |
| `communitydesk_portal_before`, `communitydesk_portal_after` | Top and bottom of the support page |
| `communitydesk_portal_form_fields` | Inside the new ticket form, to add fields |
| `communitydesk_portal_ticket_after_thread` | Below the conversation on the support page |
| `communitydesk_admin_enqueue_scripts` | The admin app loads. Enqueue add-on scripts here |

### PHP filters

| Hook | Changes |
| --- | --- |
| `communitydesk_ticket_data`, `communitydesk_pre_create_ticket`, `communitydesk_insert_ticket_row` | Ticket data before it is saved, or stop creation |
| `communitydesk_reply_body`, `communitydesk_pre_add_reply` | A reply before it is saved, or stop it |
| `communitydesk_ticket_changes` | Changes before a ticket is updated |
| `communitydesk_format_ticket`, `communitydesk_format_message` | Ticket and message data sent to the app and APIs |
| `communitydesk_statuses`, `communitydesk_priorities`, `communitydesk_sources` | The available statuses, priorities and sources |
| `communitydesk_extra_fields` | Ticket fields stored by add-ons |
| `communitydesk_settings` | Settings as read by the plugin |
| `communitydesk_auto_assign_pool`, `communitydesk_auto_assign_agent` | Who gets new tickets |
| `communitydesk_requester_priority` | Priority of new tickets |
| `communitydesk_email_definitions`, `communitydesk_email_placeholders`, `communitydesk_email_vars` | Email templates and their placeholders |
| `communitydesk_email_html`, `communitydesk_email` | The final email, or cancel it |
| `communitydesk_incoming_email` | Emails from the connected mailbox, or ignore them |
| `communitydesk_portal_ticket_data` | Tickets created on the support page, with validation |
| `communitydesk_portal_can_view`, `communitydesk_portal_statuses`, `communitydesk_portal_url` | Who sees a ticket on the support page, its tabs and links |
| `communitydesk_ticket_query_args`, `communitydesk_ticket_query_where` | The admin ticket list query |
| `communitydesk_admin_bootstrap` | Data the admin app loads at start |
| `communitydesk_allowed_mimes`, `communitydesk_portal_mimes` | Allowed file types for agents and customers |
| `communitydesk_logo_url` | The logo |
| `communitydesk_mcp_tools` | Tools offered to AI agents |

Every hook with its arguments and examples: [docs/php-hooks.md](docs/php-hooks.md).

### PHP API

`communitydesk_create_ticket()`, `communitydesk_get_ticket()`, `communitydesk_get_tickets()`, `communitydesk_update_ticket()`, `communitydesk_add_reply()`, `communitydesk_log_event()`, `communitydesk_get_messages()`, `communitydesk_delete_ticket()`, `communitydesk_get_portal_url()`, `communitydesk_send_template()`, `communitydesk_ticket_row()`, `communitydesk_is_agent()`, `communitydesk_is_admin()`, `communitydesk_get_agents()`, `communitydesk_get_statuses()`, `communitydesk_get_priorities()` and `communitydesk_get_setting()`. See [docs/php-api.md](docs/php-api.md).

### REST API

Routes under `/wp-json/communitydesk/v1` for tickets, messages, merges, bulk actions, uploads, counts, live activity, saved views, your own settings and AI agent connection, plus admin routes for settings, teams, members, canned replies, custom fields and email templates. Public routes power the support page and check each ticket's private token. Authenticate with a cookie and nonce inside WordPress, or an Application Password from other apps. See [docs/rest-api.md](docs/rest-api.md).

### JavaScript hooks

The admin app is plain JavaScript with no build step. Add sidebar sections, ticket actions and whole screens with `wp.hooks`:

| Hook | |
| --- | --- |
| `communitydesk.ready` | The app has loaded |
| `communitydesk.screenRendered`, `communitydesk.ticketRendered` | A screen or ticket was drawn |
| `communitydesk.activity` | The live check found new tickets or replies |
| `communitydesk.ticketSections` | Add sections to the ticket sidebar |
| `communitydesk.actions` | Add click actions |
| `communitydesk.screens` | Add screens with their own tab |

Helpers on `window.communitydesk`: `api()`, `toast()`, `modal()`, `confirm()`, `menu()`, `esc()`, `go()`, `reloadTicket()`, `updateTicket()`, `bootstrap` and `ticket`. See [docs/javascript-hooks.md](docs/javascript-hooks.md).

### White label in code

Force a brand for client sites with the `communitydesk_settings` and `communitydesk_logo_url` filters. See [docs/white-label.md](docs/white-label.md).

## Security

* Every database query that takes a value uses `$wpdb->prepare()`. Output is escaped, and message HTML is cleaned with `wp_kses_post` when saved and when shown.
* Admin routes check capabilities and the REST nonce. Support page routes check a random private token per ticket with `hash_equals`, and tickets, replies and ratings share a limit of 10 per hour per visitor.
* AI agent tokens are random, shown once and stored as a keyed hash. An AI agent cannot create or manage connections, and loses access as soon as its connection is revoked or its member leaves the team.
* Attachments get random file names, only allowed types are accepted, types that can hold scripts cannot be allowed for customers in the settings, and files are deleted with their ticket.
* The private link of a ticket is only sent by email, and changes when the requester changes.
* Logged in customers see the tickets of their account's email address. The plugin does not verify that address, so your site should, both at signup and when it changes.
* The mailbox password is encrypted with the security keys of the site and never sent to the browser. The connection is always encrypted.
* The public form has a hidden spam trap field.
* Ticket pages tell search engines not to index them and send no referrer, so private links do not leak.

Found a security issue? Please report it privately through the repository's Security tab instead of a public issue.

## Limitations

* **Email to ticket needs a mailbox with IMAP and a password.** Microsoft 365 only allows OAuth and is not supported yet.
* **How fast emails arrive depends on your server.** The mailbox is checked every minute at best. Many servers run scheduled tasks every 5 minutes, or only when someone visits the site.
* **No live chat.** CommunityDesk is a ticket system.
* **AI agents connect with a token, not OAuth.** Connectors that require OAuth, such as custom connectors on claude.ai, cannot connect yet.
* **Email goes out through WordPress.** Delivery depends on your host or SMTP plugin.

## Contributing

Bug reports, ideas, translations and code are welcome. Open an issue or a pull request. The plugin has PHP and JavaScript tests, see [tests/README.md](tests/README.md) for how to run them. A bug fix comes with a test that fails without it.

## Other products

Also check out our other WordPress products.

- [BerqWP](https://wordpress.org/plugins/searchpro/) Page caching and speed optimization for WordPress.
- [WP Replai](https://wpreplai.com/) An AI customer support agent that lives inside your site.
- [ElizaWP](https://elizawp.com/) An SEO MCP for AI agents that researches, writes and publishes for WordPress.
- [Berq Markdown](https://wordpress.org/plugins/berq-markdown/) Generates markdown versions of your pages for AI agents.
- [Berq Used CSS](https://wordpress.org/plugins/berq-used-css/) Removes unused CSS automatically.
- [CanvoWP](https://canvowp.com/) A completely free website builder plugin made for AI agents. No blocks, no bloat.
- [Camouflage Security](https://wordpress.org/plugins/camouflage/) A static WordPress firewall with PHP isolation.
- [Barlapse](https://wordpress.org/plugins/barlapse/) Fixes admin bar overflow in the WordPress admin.
- [Seenli Blocks](https://wordpress.org/plugins/seenli-blocks/) Conditional display blocks for logged in users and user roles.
- [Footloom Analytics](https://wordpress.org/plugins/footloom/) A self hosted alternative to Google Analytics.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

GPLv2 or later. Free to use, change and share.
