# CommunityDesk developer documentation

CommunityDesk is free and open source. Everything a help desk does can be changed or extended from your own plugin, without editing CommunityDesk itself.

## What you can extend

| Layer | Use it to | Guide |
| --- | --- | --- |
| PHP hooks | React to ticket events, change data, emails, the support page and permissions | [php-hooks.md](php-hooks.md) |
| PHP API | Create, read and update tickets from your own code | [php-api.md](php-api.md) |
| REST API | Connect other apps and services | [rest-api.md](rest-api.md) |
| JavaScript hooks | Add sidebar sections, buttons and whole screens to the admin app | [javascript-hooks.md](javascript-hooks.md) |
| White label | Rebrand the help desk without code, or force a brand with code | [white-label.md](white-label.md) |
| Email to ticket | Set up the mailbox, understand its rules and solve problems | [email-to-ticket.md](email-to-ticket.md) |
| MCP server | Let each member connect their own AI agent, and add tools for it | [mcp.md](mcp.md) |

## Shortcode

`[communitydesk]` shows the support portal. Two optional attributes:

| Attribute | Values |
| --- | --- |
| `view` | What shows first: `new` (the form), `tickets` (the logged in user's tickets, or the find form for visitors) or `find`. Links inside the portal still switch views |
| `nav` | `no` hides the portal tabs |

For example `[communitydesk view="new" nav="no"]` is a ticket form on its own. Ticket links in emails always open the support page chosen in Settings. The Shortcodes screen in the help desk lists these with copy buttons.

## Quick start

1. Create a plugin folder with a main PHP file.
2. Wait for CommunityDesk to load, then register your hooks.
3. Prefix every function, hook callback namespace and screen id with your own prefix.

```php
<?php
/**
 * Plugin Name: My Help Desk Add-on
 * Requires Plugins: communitydesk
 */

add_action( 'communitydesk_loaded', function () {
	add_action( 'communitydesk_ticket_created', function ( $ticket ) {
		error_log( 'New ticket ' . $ticket->ticket_key . ' from ' . $ticket->requester_email );
	} );
} );
```

## Complete example

The folder [examples/communitydesk-example-addon](examples/communitydesk-example-addon) is a working add-on. It is tested against the plugin and shows:

* an extra field on the support form, with validation, stored on the ticket
* a tag added automatically when a ticket mentions a refund
* a new email placeholder, `{order_number}`
* a sidebar section and a button on the admin ticket screen
* a new admin screen with its own tab

Copy the folder into `wp-content/plugins`, activate it and open the help desk.

## Ground rules

* **Stable surface.** Hooks, `communitydesk_*()` functions, REST routes and `window.communitydesk` are the public API. Class methods in `includes/` are internal and may change between versions.
* **Security is yours too.** The PHP API does not check capabilities, the same as WordPress core functions. Check `communitydesk_is_agent()` or `current_user_can()` before you act for a visitor. Escape what you output and prepare every SQL value.
* **Ticket objects.** Hooks pass the raw ticket row, an object with the database columns listed in [php-hooks.md](php-hooks.md#the-ticket-row). The PHP API and REST API return formatted arrays.
* **Text domain.** Use your own text domain for strings you add.

## Data model

| Table | Holds |
| --- | --- |
| `{prefix}cdesk_tickets` | One row per ticket |
| `{prefix}cdesk_messages` | Customer replies, agent replies, private notes, automated messages and history events |

Options are prefixed `cdesk_`. Members of the help desk have the `cdesk_agent` capability, help desk admins also have `cdesk_admin`.
