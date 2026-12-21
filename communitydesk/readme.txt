=== CommunityDesk ===
Contributors: thevisionofhamza
Tags: helpdesk, help desk, support ticket, customer support, ticket system
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A help desk for WordPress with a customer portal, team assignment, saved views, canned replies and email templates.

== Description ==

CommunityDesk turns WordPress into a help desk for your team. Customers open and follow tickets on a support page, and your team answers them in a fast app in wp-admin. Every ticket, message and file stays in your own WordPress site.

CommunityDesk is completely free. There is no pro version, no paid add-on and no upsell, now or later. It is a gift to the WordPress community.

* Ticket inbox with search, filters, saved views, status lists and folders for Archive, Spam and Trash.
* Ticket screen with replies, private notes, attachments, canned replies and a full history of changes.
* Assign tickets to agents and teams, add followers, CC more people, tags, priority and custom fields.
* Merge tickets from the same requester and see similar tickets.
* Team management. Add agents or admins and group them into teams.
* Editable email templates with placeholders, live preview and test emails.
* Customer portal via the `[communitydesk]` shortcode. Logged in customers see all their tickets with Active, Resolved and All tabs and search, open new tickets, reply with attachments, mark tickets solved and rate the support.
* Guests open tickets without an account and reach them through the private link in every email. They can also ask for their ticket links by email.
* Drag and drop attachments on the support page and in the agent reply box.
* Auto assign. New tickets are shared in turn between the members you choose.
* Personal reply signatures for every team member.
* Live updates. The admin shows new tickets and replies as they arrive, and open ticket pages show new answers to customers.
* AI agents over MCP. Each team member can connect their own AI agent, such as Claude Code or Cursor, limited to working on tickets. Admins see and revoke connections on the Team screen, and messages written by AI agents are labeled.
* Customer attachment settings for allowed file types, files per message and size.
* White label. Your logo, product name, accent color, admin menu label and icon, email footer and plugin name.
* Built in Docs and Shortcodes screens.
* Works on phones and tablets, in the admin and on the support page.
* Built to be extended. Actions and filters for the whole ticket lifecycle, emails, the support page and permissions, a PHP API, a REST API and JavaScript hooks for the admin app.

= Customer replies =

Customers reply on the support page, either logged in or through the private ticket link included in every email. Replying to the email itself is not turned into a ticket reply.

= For developers =

Add-ons can hook into every part of the help desk. A few examples:

* `communitydesk_ticket_created`, `communitydesk_reply_added` and `communitydesk_ticket_status_changed` to sync tickets with other tools.
* `communitydesk_portal_form_fields` and `communitydesk_portal_ticket_data` to add fields to the support form.
* `communitydesk_email_definitions` to register new email templates that admins can edit.
* `communitydesk_create_ticket()` and `communitydesk_add_reply()` to create tickets and replies from your code.
* The `communitydesk.ticketSections` and `communitydesk.screens` JavaScript filters to add sidebar sections and screens to the admin app.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install it from the Plugins screen.
2. Activate the plugin. A Support page with the form is created for you.
3. Open Tickets in the admin menu.

== Frequently Asked Questions ==

= Who can use the help desk? =

Site administrators get access on activation. Add more people under Team. Agents work on tickets. Admins can also manage the team, email templates, canned replies, custom fields and settings.

= Are attachments private? =

Attachments are stored in `wp-content/uploads/communitydesk` with random file names, so their links cannot be guessed. Every folder has an index file so none can be listed, and on Apache a rules file also blocks folder listing and scripts. Links are only shown to people who can open the ticket. Attachments are deleted together with their ticket.

= Is there a paid version? =

No. CommunityDesk is free, with no pro version and no paid add-ons.

= Can I connect an AI agent? =

Yes. Click your name at the top right of the help desk and choose AI agent connection. You get a personal token for the built in MCP server. AI agents that require OAuth cannot connect yet.

== Changelog ==

= 1.3.0 =
* Attachment folders can no longer be listed, including the year and month folders.
* AI agents are limited to ticket work. They can no longer manage members, teams, settings, email templates or custom fields.

= 1.2.0 =
* MCP server so each member can connect their own AI agent, with connections shown and revoked on the Team screen.
* Messages written by AI agents are labeled in the admin.
* Live updates for new tickets and replies in the admin.
* Personal reply signatures.
* Customer attachment settings for file types, file count and size.
* Shortcodes screen, and view and nav attributes for the shortcode.
* Docs screen with a searchable user guide.
* The support page no longer shows a log out link.
* Team screen redesign with clear role descriptions.
* Mobile friendly admin and clear tooltips on icons.
* Attachments are deleted with their ticket, and uninstall removes the uploads folder when you choose to delete all data.
* Fix: uploaded files no longer get a double extension.

= 1.1.0 =
* Hooks, PHP API and JavaScript hooks for add-ons.
* White label settings.
* Auto assign new tickets.
* Drag and drop attachments.

= 1.0.0 =
* First release.
