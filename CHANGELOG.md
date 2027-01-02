# Changelog

All notable changes to CommunityDesk. Versions follow [Semantic Versioning](https://semver.org).

## 1.4.0

* Email to ticket. Connect a mailbox over IMAP, and customers answer tickets by replying to the email.
* New emails can open a ticket. This is optional.
* Emails with a doubtful sender wait for approval by an agent.
* Red number in the WordPress menu with the tickets that wait for you.
* New ticket: find an existing WordPress user by name or email, or type the details yourself.
* Emails have a cleaner design without boxes and borders.
* Fixed: error messages at the bottom of the screen had no background and were hard to read.
* `communitydesk_incoming_email` filter.

## 1.3.1

* Replies and new tickets that an AI agent writes to a customer are drafts first. They are sent after you confirm the exact text.
* Setup for Codex and OpenCode in the docs.
* The readme covers every feature.

## 1.3.0

* Priority by user role. New tickets start with the priority you set for the customer's WordPress role.
* My profile, with a name shown to customers that can differ from the WordPress name.
* Sort the ticket list by priority. Saved views remember their sort order.
* Type # in the reply box to pick a canned reply.
* Canned replies list their placeholders, click one to insert it. Email templates list only the ones that work in them, and the Docs screen has a full reference.
* `communitydesk_requester_priority` filter for your own priority rules.
* Security: the new ticket form no longer returns the private ticket link, it is only sent by email.
* Security: the private link of a ticket changes when its requester changes.
* Security: HTML inside a message can no longer trigger actions in the admin app.
* Security: SVG, XML and other file types that can hold scripts cannot be allowed as customer attachments in the settings.
* Security: the hourly limit counts an IPv6 network as one visitor, and ratings are limited too.
* Fix: New reply on the Canned replies screen did nothing once a reply was saved.
* Fix: a view saved while a status, folder or other sidebar item was open now keeps it, not only the added filters.
* Fix: when an AI agent merged two tickets, the ticket to keep went to the trash instead of the duplicate.

## 1.2.2

* Attachment folders can no longer be listed, including the year and month folders.
* AI agents are limited to ticket work. They can no longer manage members, teams, settings, email templates or custom fields.

## 1.2.0

* MCP server so each team member can connect their own AI agent, such as Claude Code or Cursor. Connections are shown and revoked on the Team screen.
* Messages written by AI agents carry a label in the admin.
* Live updates for new tickets and replies in the admin.
* Personal reply signatures.
* Customer attachment settings for file types, files per message and size.
* Shortcodes screen, plus `view` and `nav` attributes for the `[communitydesk]` shortcode.
* Docs screen with a searchable user guide.
* Team screen redesign with clear role descriptions.
* Mobile friendly admin and tooltips on icon buttons.
* The support page no longer shows a log out link.
* Attachments are deleted with their ticket, and uninstall removes the uploads folder when you choose to delete all data.
* Fix: uploaded files no longer get a double extension.

## 1.1.0

* Hooks, PHP API and JavaScript hooks for add-ons.
* White label settings.
* Auto assign new tickets.
* Drag and drop attachments.

## 1.0.0

* First release.
