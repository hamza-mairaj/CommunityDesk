=== CommunityDesk: Help Desk and Support Ticket System with AI Agents MCP Support ===
Contributors: thevisionofhamza
Tags: help desk, helpdesk, support ticket, customer support, ticketing
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free help desk and support ticket system. Answer tickets in WordPress or from AI agents like Claude Code, Cursor and Codex over MCP.

== Description ==

CommunityDesk turns your WordPress site into a help desk. Customers open and follow support tickets on a page of your site. Your team answers them in a fast inbox inside wp-admin. Every ticket, message and file stays in your own WordPress site, so there is no separate service to sign up for and no monthly bill per agent.

**CommunityDesk is completely free.** There is no pro version, no paid add-on and no upsell, now or later. It is a gift to the WordPress community.

= Answer tickets from your AI agent =

You no longer have to switch to the WordPress admin to answer a ticket. Connect the AI agent you already use, such as Claude Code, Cursor, Codex or OpenCode, and work on tickets from there. Ask it to list what needs an answer, sum up a long conversation or write a reply.

**You approve before anything is sent.** When your AI agent writes a reply, CommunityDesk does not send it. It gives back a draft, and the agent is told to show it to you. Once you confirm, that exact text is sent to the customer. If the text changes, it becomes a new draft.

= Who it is for =

* Site owners and small teams who need a support ticket system without a hosted service.
* Agencies and freelancers who run support for clients and want to white label it.
* Developers who want a help desk they can extend with hooks, a PHP API, a REST API and JavaScript hooks.

= Customer portal =

Add the `[communitydesk]` shortcode to a page. A Support page with the shortcode is created for you when you activate the plugin.

* Guests open tickets without an account. Each ticket has a private link that is emailed to the customer. They can ask for their links again by email.
* Logged in customers see all their tickets with Active, Resolved and All tabs and a search box.
* Customers reply, attach files, mark a ticket solved and rate the support they received.
* An open ticket page checks for new answers on its own, so customers see replies without reloading.
* Add your own fields to the form, such as an order number or a plan, and mark them required.
* Choose which file types customers may upload, how many files per message and the size limit.
* Shortcode options: `view="new"`, `view="tickets"` or `view="find"` choose the first screen, and `nav="no"` hides the tabs.

= Email to ticket =

* Connect a mailbox, such as tickets@example.com, and customers answer by simply replying to the email. Also known as email piping.
* Works with Zoho Mail, Gmail and any provider that offers IMAP with a password.
* New emails can open a ticket too. You choose.
* Replies with a doubtful sender wait until an agent approves them, because the sender of an email is easy to fake.
* Out of office replies, newsletters and bounces are ignored.
* The mailbox is only read. Nothing in it is changed or deleted.

= Ticket inbox for your team =

* Open tickets for customers yourself, for example after a phone call, and send the first message as your reply. Pick an existing WordPress user or type a name and email.
* A red number in the WordPress menu shows how many tickets wait for you, on every admin page.
* Views for tickets to handle, your open tickets, every status, and folders for Archive, Spam and Trash.
* Filters by agent, status, priority, team, tag, language, rating, attachments and dates. Save any combination with its sort order as a named view that the whole team can use.
* Priority by user role, so tickets from VIP customers or members start higher, and a Priority first sort.
* Search across subjects, requesters and message text.
* Bulk actions to change status, assignee or priority, or move tickets to another folder.
* Statuses Open, Pending, On hold, Solved and Closed. A customer reply reopens a solved ticket.
* Priorities, tags, followers, CC, custom fields and a full history of every change.
* Merge duplicate tickets, see other tickets from the same customer and find similar ones.
* Change the requester of a ticket. The old private link stops working.
* New tickets and replies appear in the admin on their own, with a notice and a count in the browser tab. No need to refresh.

= Replies and notes =

* A rich text editor with images, links, lists and code.
* Private notes that only your team can see.
* Canned replies with placeholders such as the customer name and the ticket ID. Type # in the reply box to insert one.
* A personal signature for every team member, added to their replies.
* Every team member can choose the name customers see, separate from their WordPress name.
* Drag and drop attachments, and set the ticket status in the same click as sending the reply. Press Ctrl and Enter, or Cmd and Enter, to send.

= Team, teams and auto assign =

* Two roles. Agents work on tickets. Admins also manage the team, templates and settings. A help desk role does not change a person's WordPress role.
* Group members into teams. New ticket emails go to the members of the ticket's team.
* Assignees and followers get an email about customer replies and private notes.
* Auto assign shares new tickets in turn between the members who have it switched on.

= Email templates =

Eight editable emails: new ticket confirmation, agent reply, ticket solved, ticket links, new ticket notification, customer reply notification, ticket assigned and private note. Turn each one on or off, edit the subject and body, preview it and send yourself a test. Every template lists the placeholders that work in it. Set the sender name and address in Settings.

= AI agents over MCP =

CommunityDesk includes a [Model Context Protocol](https://modelcontextprotocol.io) server. Each team member can connect their own AI agent, such as Claude Code, Cursor, Codex, OpenCode or any other client that supports MCP servers with a token.

* The agent works on tickets as that member. It can search, read, reply to, update, create and merge tickets.
* Replies to customers are drafts first and go out after you confirm them. Private notes are saved right away.
* It cannot manage members, teams, settings or email templates. Those stay with people.
* Members create and revoke their own connection. Admins see every connection on the Team screen and can revoke any of them.
* Tokens are shown once and stored as a hash.
* Messages written by an AI agent carry an "AI agent" label in the admin. Customers do not see it.

= White label =

Use your own logo, accent color, product name, admin menu label and icon, and email footer. Rename the plugin in the plugins list and hide its author. The logo can also show on the support page and in emails. Good for client sites.

= Security =

* Every ticket has a random private link that is only sent by email.
* Attachments get random file names, and their folders cannot be listed.
* The public form has a hidden spam trap and an hourly limit per visitor.
* Ticket pages stay out of search engines, and private links are not passed on to other sites.

= Built in guide =

A searchable Docs screen explains every feature, and a Shortcodes screen lists every shortcode option with a copy button. The admin and the support page work on phones and tablets.

= For developers =

CommunityDesk is built to be extended from your own plugin. Hooks and functions use the `communitydesk_` prefix, JavaScript hooks use `communitydesk.` and the REST API lives at `communitydesk/v1`.

* Actions and filters for the whole ticket lifecycle, emails, the support page, permissions and AI agent tools. Examples are `communitydesk_ticket_created`, `communitydesk_reply_added`, `communitydesk_ticket_status_changed` and `communitydesk_mcp_tools`.
* A PHP API, including `communitydesk_create_ticket()` and `communitydesk_add_reply()`.
* A REST API for tickets, messages, merges, bulk actions, uploads and live activity.
* JavaScript hooks such as `communitydesk.ticketSections` and `communitydesk.screens` to add sidebar sections and whole screens to the admin app. It is plain JavaScript with no build step.

Full developer documentation and a tested example add-on are on GitHub.

= Contribute on GitHub =

We appreciate contributions. CommunityDesk is open source and developed on GitHub. Report a bug, suggest a feature or send a pull request at [github.com/hamza-mairaj/CommunityDesk](https://github.com/hamza-mairaj/CommunityDesk). Translations, documentation fixes and small improvements are all welcome.

= Other products =

Also check out our other WordPress products.

* [BerqWP](https://wordpress.org/plugins/searchpro/) Page caching and speed optimization for WordPress.
* [WP Replai](https://wpreplai.com/) An AI customer support agent that lives inside your site.
* [ElizaWP](https://elizawp.com/) An SEO MCP for AI agents that researches, writes and publishes for WordPress.
* [Berq Markdown](https://wordpress.org/plugins/berq-markdown/) Generates markdown versions of your pages for AI agents.
* [Berq Used CSS](https://wordpress.org/plugins/berq-used-css/) Removes unused CSS automatically.
* [CanvoWP](https://canvowp.com/) A completely free website builder plugin made for AI agents. No blocks, no bloat.
* [Camouflage Security](https://wordpress.org/plugins/camouflage/) A static WordPress firewall with PHP isolation.
* [Barlapse](https://wordpress.org/plugins/barlapse/) Fixes admin bar overflow in the WordPress admin.
* [Seenli Blocks](https://wordpress.org/plugins/seenli-blocks/) Conditional display blocks for logged in users and user roles.
* [Footloom Analytics](https://wordpress.org/plugins/footloom/) A self hosted alternative to Google Analytics.

= Privacy =

CommunityDesk sets no tracking cookies and makes no external requests, except to your own mail server when you connect a mailbox. Tickets, messages and files are stored on your own site. Customer names and email addresses are stored with their tickets, so mention your support page in your privacy policy. Tickets and attachments are deleted together when you delete a ticket, and all data can be removed when you uninstall the plugin if you switch that on in Settings.

== Installation ==

1. In your WordPress admin go to Plugins, Add New, search for CommunityDesk and click Install Now, then Activate. Or upload the `communitydesk` folder to `/wp-content/plugins/`.
2. A Support page with the `[communitydesk]` shortcode is created for you. Every site administrator becomes an Admin in the help desk.
3. Open Tickets in the admin menu. Under Settings, set the sender name and email and check the support page.
4. Under Team, add the people who answer tickets.
5. Add the Support page to your menu so customers can find it.

Outgoing email goes through WordPress, so an SMTP plugin is a good idea on most hosts.

== Frequently Asked Questions ==

= Is CommunityDesk really free? =

Yes. There is no pro version, no paid add-on and no upsell. It is released under the GPL.

= Who can use the help desk? =

Site administrators get access on activation. Add more people under Team. Agents work on tickets. Admins can also manage the team, email templates, canned replies, custom fields and settings.

= Do customers need an account? =

No. Guests get a private link to their ticket by email. Customers who are logged in see all their tickets on the support page. Tickets are matched by the email address of the account, so make sure your site verifies it.

= Can customers reply by email? =

Yes, when you connect a mailbox in Settings. Use an address only for the help desk, such as tickets@example.com. Zoho Mail, Gmail with an app password and most web hosts work. Microsoft 365 is not supported yet. Without a mailbox, customers reply on the support page. The Docs screen in the help desk explains the setup step by step.

= How fast do replies by email show up? =

The plugin asks WordPress to check the mailbox every minute. Many servers run scheduled tasks every 5 minutes, or only when someone visits the site, so it can take some minutes. For faster answers, set up a cron job that runs every minute. The Check now button reads new emails right away.

= The mail server refuses my login. What can I do? =

Use an app password instead of your normal password, and create it while you are signed in as the user who owns the support mailbox. Also check that IMAP is turned on and that the server name is the one your provider shows.

= Are attachments private? =

Attachments are stored in `wp-content/uploads/communitydesk` with random file names, so their links cannot be guessed. Every folder has an index file so none can be listed, and on Apache a rules file also blocks folder listing and scripts. Links are only shown to people who can open the ticket. Attachments are deleted together with their ticket.

= Can I connect an AI agent? =

Yes. Click your name at the top right of the help desk and choose AI agent connection. You get a personal token for the built in MCP server. The agent can work on tickets as you but cannot manage members, teams or settings. AI agents that require OAuth cannot connect yet.

= Can my AI agent send a reply without asking me? =

The plugin never sends a reply on the first request. It returns a draft with a code that only fits that exact text, and tells the AI agent to show you the draft and wait for your approval. Your AI client is what asks you, so keep its own permission prompts switched on if you want a second check.

= Can I white label it for my clients? =

Yes. Under Settings you can set your own logo, accent color, product name, menu label and icon, and email footer.

= Does it have live chat? =

No. CommunityDesk is a ticket system.

= How do I add my own fields, emails or screens? =

Use the hooks, PHP API, REST API and JavaScript hooks. The documentation and an example add-on are on GitHub.

= How can I contribute? =

Open an issue or a pull request on [GitHub](https://github.com/hamza-mairaj/CommunityDesk). We appreciate bug reports, ideas, translations and code.

== Screenshots ==

1. The ticket inbox with saved views, filters and status lists.
2. A ticket with the full conversation, private notes and the details sidebar.
3. The support page where customers open a ticket.
4. A customer following their ticket and replying from their private link.
5. Team members with roles, teams, auto assign and AI agent connections.
6. Editable email templates with placeholders and test emails.
7. Settings for customer attachments, tickets and branding.
8. Connecting your own AI agent over MCP.
9. The built in Docs screen.
10. The help desk on a phone.

== Changelog ==

= 1.4.0 =
* Email to ticket. Connect a mailbox over IMAP, and customers answer tickets by replying to the email.
* New emails can open a ticket. This is optional.
* Emails with a doubtful sender wait for approval by an agent.
* Red number in the WordPress menu with the tickets that wait for you.
* New ticket: find an existing WordPress user by name or email, or type the details yourself.
* Emails have a cleaner design without boxes and borders.
* Fix: error messages at the bottom of the screen had no background and were hard to read.

= 1.3.1 =
* Replies and new tickets that an AI agent writes to a customer are drafts first. They are sent after you confirm the exact text.
* The readme covers every feature.

= 1.3.0 =
* Priority by user role. New tickets start with the priority you set for the customer's WordPress role.
* My profile, with a name shown to customers that can differ from the WordPress name.
* Sort the ticket list by priority. Saved views remember their sort order.
* Type # in the reply box to pick a canned reply.
* Canned replies and email templates list the placeholders that work in them, click one to insert it.
* Security: the new ticket form no longer returns the private ticket link, it is only sent by email.
* Security: the private link of a ticket changes when its requester changes.
* Security: HTML inside a message can no longer trigger actions in the admin app.
* Security: SVG, XML and other file types that can hold scripts cannot be allowed as customer attachments in the settings.
* Security: the hourly limit counts an IPv6 network as one visitor, and ratings are limited too.
* Fix: New reply on the Canned replies screen did nothing once a reply was saved.
* Fix: a view saved while a status, folder or other sidebar item was open now keeps it.
* Fix: when an AI agent merged two tickets, the ticket to keep went to the trash instead of the duplicate.

= 1.2.2 =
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

== Upgrade Notice ==

= 1.4.0 =
Customers can now answer tickets by replying to the email. Connect a mailbox in the settings to turn it on.

= 1.3.1 =
AI agents now show you a draft before a reply is sent to a customer.

= 1.3.0 =
Security fixes for private ticket links, message content and attachments. Please update.
