# PHP hooks

Register hooks inside a `communitydesk_loaded` callback so they exist before the help desk does any work.

```php
add_action( 'communitydesk_loaded', function () {
	add_filter( 'communitydesk_priorities', 'myaddon_priorities' );
} );
```

## The ticket row

Hooks that pass `$ticket` pass the raw database row. Its properties:

| Property | Notes |
| --- | --- |
| `id` | Ticket id |
| `ticket_key` | Six character id shown to people, for example `X8BVXN` |
| `subject` | |
| `requester_name`, `requester_email` | |
| `cc` | JSON list of emails |
| `agent_id` | Assigned user, `0` when unassigned |
| `team_id` | |
| `followers` | Packed list of user ids, use `communitydesk_get_ticket()` for an array |
| `status` | `open`, `pending`, `on_hold`, `solved`, `closed` or your own |
| `folder` | `inbox`, `archive`, `spam` or `trash` |
| `priority` | `low`, `medium`, `high`, `urgent` or your own |
| `source` | `portal`, `admin` or your own |
| `language`, `rating`, `tags` | `rating` is `good`, `bad` or empty |
| `custom_fields` | JSON object |
| `has_attachments` | `0` or `1` |
| `access_token` | Secret for the private customer link. Never show it to anyone but the requester |
| `created_at`, `last_message_at`, `last_activity_at` | UTC, MySQL format |

Need the friendly version? Pass the row to `communitydesk_get_ticket( $ticket->id )`.

---

## Ticket lifecycle

### `communitydesk_ticket_data` (filter)

Filters the data used to create any ticket, from the portal, the admin or `communitydesk_create_ticket()`.

| Parameter | Type | |
| --- | --- | --- |
| `$data` | array | Same keys as [`communitydesk_create_ticket()`](php-api.md#communitydesk_create_ticket) |

### `communitydesk_pre_create_ticket` (filter)

Return a `WP_Error` to stop a ticket from being created, for example after a spam check. Return `null` to continue.

| Parameter | Type | |
| --- | --- | --- |
| `$pre` | null | |
| `$data` | array | Ticket data |

```php
add_filter( 'communitydesk_pre_create_ticket', function ( $pre, $data ) {
	if ( str_ends_with( $data['email'], '@spam.test' ) ) {
		return new WP_Error( 'myaddon_spam', __( 'We could not accept this request.', 'myaddon' ) );
	}
	return $pre;
}, 10, 2 );
```

### `communitydesk_insert_ticket_row` (filter)

Filters the database columns right before a new ticket is inserted.

| Parameter | Type | |
| --- | --- | --- |
| `$row` | array | Column values |
| `$data` | array | Ticket data |

### `communitydesk_ticket_created` (action)

Fires after a ticket and its first message are saved and emails are sent.

| Parameter | Type | |
| --- | --- | --- |
| `$ticket` | object | Ticket row |
| `$data` | array | Ticket data |

### `communitydesk_reply_body` (filter)

Filters the HTML of a reply or note before it is saved. The result is still sanitized with `wp_kses_post`.

| Parameter | Type | |
| --- | --- | --- |
| `$body` | string | HTML |
| `$type` | string | `customer`, `agent` or `note` |
| `$ticket` | object | Ticket row |

### `communitydesk_pre_add_reply` (filter)

Return a `WP_Error` to stop a reply or note.

| Parameter | Type | |
| --- | --- | --- |
| `$pre` | null | |
| `$ticket` | object | Ticket row |
| `$type` | string | `customer`, `agent` or `note` |
| `$body` | string | HTML |

### `communitydesk_reply_added` (action)

Fires after a customer reply, agent reply or private note is saved and emails are sent.

| Parameter | Type | |
| --- | --- | --- |
| `$message_id` | int | |
| `$ticket` | object | Ticket row, read again after the reply |
| `$type` | string | `customer`, `agent` or `note` |

### `communitydesk_message_inserted` (action)

Fires for every stored message, including history events and automated messages.

| Parameter | Type | |
| --- | --- | --- |
| `$message_id` | int | |
| `$ticket_id` | int | |
| `$type` | string | `customer`, `agent`, `note`, `auto` or `event` |

### `communitydesk_ticket_changes` (filter)

Filters requested changes before a ticket is updated. Keys are listed in [`communitydesk_update_ticket()`](php-api.md#communitydesk_update_ticket).

| Parameter | Type | |
| --- | --- | --- |
| `$changes` | array | |
| `$ticket` | object | Ticket row before the update |

### `communitydesk_ticket_updated` (action)

Fires after a ticket is updated.

| Parameter | Type | |
| --- | --- | --- |
| `$ticket` | object | Ticket row after the update |
| `$old` | object | Ticket row before the update |
| `$data` | array | Columns that changed and their new values |

### `communitydesk_ticket_status_changed` (action)

| Parameter | Type | |
| --- | --- | --- |
| `$ticket` | object | Ticket row |
| `$new_status` | string | |
| `$old_status` | string | |

```php
add_action( 'communitydesk_ticket_status_changed', function ( $ticket, $new, $old ) {
	if ( 'solved' === $new ) {
		myaddon_send_survey( $ticket->requester_email );
	}
}, 10, 3 );
```

### `communitydesk_ticket_assigned` (action)

Fires when a ticket is assigned, reassigned or unassigned.

| Parameter | Type | |
| --- | --- | --- |
| `$ticket` | object | Ticket row |
| `$new_agent_id` | int | `0` when unassigned |
| `$old_agent_id` | int | |

### `communitydesk_ticket_moved` (action)

Fires when a ticket moves between inbox, archive, spam and trash.

| Parameter | Type | |
| --- | --- | --- |
| `$ticket` | object | Ticket row |
| `$new_folder` | string | |
| `$old_folder` | string | |

### `communitydesk_ticket_rated` (action)

| Parameter | Type | |
| --- | --- | --- |
| `$ticket` | object | Ticket row |
| `$rating` | string | `good`, `bad` or empty |

### `communitydesk_tickets_merged` (action)

| Parameter | Type | |
| --- | --- | --- |
| `$target` | object | Ticket that was kept |
| `$source` | object | Ticket that was merged and moved to the trash |

### `communitydesk_before_delete_ticket` (action)

Fires right before a ticket and its messages are deleted for good. The ticket can still be read.

| Parameter | Type | |
| --- | --- | --- |
| `$ticket` | object | Ticket row |

### `communitydesk_ticket_deleted` (action)

| Parameter | Type | |
| --- | --- | --- |
| `$id` | int | |
| `$ticket` | object | Ticket row as it was |

---

## Fields, statuses and labels

### `communitydesk_statuses` (filter)

Rename statuses or add your own. Added statuses count as active, only `solved` and `closed` count as resolved.

```php
add_filter( 'communitydesk_statuses', function ( $statuses ) {
	$statuses['waiting_vendor'] = __( 'Waiting on vendor', 'myaddon' );
	return $statuses;
} );
```

### `communitydesk_priorities` (filter)

Labels keyed by priority, from lowest to highest. The order decides which priority wins for users with several roles, and the Priority first sort.

### `communitydesk_sources` (filter)

Register a source before you create tickets with it, otherwise the ticket falls back to `portal`.

```php
add_filter( 'communitydesk_sources', function ( $sources ) {
	$sources['woocommerce'] = __( 'WooCommerce', 'myaddon' );
	return $sources;
} );
```

### `communitydesk_extra_fields` (filter)

Store your own values on tickets next to the custom fields admins create. They are not listed on the Custom fields screen or the support form, show them yourself. Each field needs a `key` and a `type`: `text`, `textarea`, `url`, or `select` with `options`. Values are read from and written to `custom_fields`.

```php
add_filter( 'communitydesk_extra_fields', function ( $fields ) {
	$fields[] = array( 'key' => 'order_number', 'type' => 'text' );
	return $fields;
} );
```

### `communitydesk_format_ticket` (filter)

Filters ticket data sent to the admin app, the REST API and the PHP API. Add keys to show extra data in the admin app.

| Parameter | Type | |
| --- | --- | --- |
| `$data` | array | Formatted ticket |
| `$ticket` | object | Ticket row |

### `communitydesk_format_message` (filter)

| Parameter | Type | |
| --- | --- | --- |
| `$data` | array | Formatted message |
| `$message` | object | Message row |

### `communitydesk_settings` (filter)

Filters the general settings every time they are read. Use it to force values, for example one brand across a multisite network. See [white-label.md](white-label.md).

---

## Assignment and team

### `communitydesk_auto_assign_pool` (filter)

Members who take turns receiving new portal tickets. By default, members with auto assign switched on, ordered by user id.

| Parameter | Type | |
| --- | --- | --- |
| `$ids` | int[] | User ids in turn order |

### `communitydesk_auto_assign_agent` (filter)

The agent a new portal ticket is assigned to. Return `0` to leave it unassigned. Use it for your own rules, such as routing by language.

| Parameter | Type | |
| --- | --- | --- |
| `$agent_id` | int | The member whose turn it is, or `0` |
| `$data` | array | Ticket data |

```php
add_filter( 'communitydesk_auto_assign_agent', function ( $agent_id, $data ) {
	return 'de_DE' === ( $data['language'] ?? '' ) ? 12 : $agent_id;
}, 10, 2 );
```

### `communitydesk_requester_priority` (filter)

The priority of a new ticket that was created without one. Use it for your own rules, such as total spend or an active subscription.

| Parameter | Type | |
| --- | --- | --- |
| `$priority` | string | Priority from the user role rules, or an empty string for `medium` |
| `$email` | string | Requester email. Visitors type it themselves, it is not verified |
| `$data` | array | Ticket data |

```php
add_filter( 'communitydesk_requester_priority', function ( $priority, $email ) {
	return myaddon_has_active_plan( $email ) ? 'high' : $priority;
}, 10, 2 );
```

### `communitydesk_member_added` (action)

| Parameter | Type | |
| --- | --- | --- |
| `$user` | WP_User | |
| `$role` | string | `agent` or `admin` |

### `communitydesk_mcp_tools` (filter), `communitydesk_mcp_connected` and `communitydesk_mcp_revoked` (actions)

Add tools for AI agents and react to connections. See [mcp.md](mcp.md).

### `communitydesk_member_removed` (action)

Fires after a user leaves the help desk. Their tickets are already unassigned.

| Parameter | Type | |
| --- | --- | --- |
| `$user` | WP_User | |

---

## Emails

### `communitydesk_email_definitions` (filter)

Register a new email template. Admins can edit and switch it off on the Email templates screen. Send it with [`communitydesk_send_template()`](php-api.md#communitydesk_send_template).

```php
add_filter( 'communitydesk_email_definitions', function ( $templates ) {
	$templates['myaddon_follow_up'] = array(
		'label'       => __( 'Follow up', 'myaddon' ),
		'description' => __( 'Sent three days after a ticket is solved.', 'myaddon' ),
		'recipient'   => 'customer',
		'subject'     => __( 'How did we do on {ticket_subject}?', 'myaddon' ),
		'body'        => __( '<p>Hi {requester_name},</p><p>Was your issue fully solved?</p>', 'myaddon' ),
	);
	return $templates;
} );
```

### `communitydesk_email_placeholders` (filter)

Lists placeholders in the template editor. Fill their values with `communitydesk_email_vars`. Yours show on every template except Ticket links, which is not about one ticket.

Built in placeholders, for the subject and body of email templates:

| Placeholder | Value |
| --- | --- |
| `{brand_name}`, `{site_name}` | Brand name from Settings, site title |
| `{ticket_id}`, `{ticket_subject}`, `{ticket_status}`, `{ticket_priority}` | Ticket details, `{ticket_id}` is the six character key |
| `{requester_name}`, `{requester_email}` | The customer |
| `{agent_name}` | Assigned agent, empty when nobody is assigned. In emails to the team, the person who gets the email |
| `{author_name}` | Who wrote the message |
| `{message}` | Message content. Empty in Ticket solved and Ticket assigned |
| `{ticket_url}`, `{admin_ticket_url}` | Customer link and admin link to the ticket |
| `{rating_good_url}`, `{rating_bad_url}` | Links to rate the support |
| `{ticket_list}` | List of ticket links, only in Ticket links. That email also has `{brand_name}`, `{site_name}` and `{requester_email}`, nothing else |

Canned replies have their own list, filled in the browser when an agent inserts one: `{requester_name}`, `{requester_email}`, `{ticket_id}`, `{ticket_subject}` and `{agent_name}` (the person who inserts it). This filter does not change it.

| Parameter | Type | |
| --- | --- | --- |
| `$placeholders` | array | Descriptions keyed by placeholder, for example `{order_number}` |

### `communitydesk_email_vars` (filter)

Placeholder values for a ticket email. Values are escaped when the body is rendered, keys ending in `_url}` are escaped as links.

| Parameter | Type | |
| --- | --- | --- |
| `$vars` | array | Values keyed by placeholder |
| `$ticket` | object | Ticket row |
| `$extra` | array | `message` holds the message HTML |
| `$recipient` | WP_User or null | Agent receiving the email, `null` for customers |

### `communitydesk_email_html` (filter)

The full HTML of every email. Replace the layout with your own design here.

| Parameter | Type | |
| --- | --- | --- |
| `$html` | string | Full email |
| `$content` | string | Body inside the layout |

### `communitydesk_email` (filter)

The email right before it is sent. Change recipients or headers, or return `false` to cancel it.

| Parameter | Type | |
| --- | --- | --- |
| `$email` | array | `to`, `subject`, `html`, `headers` |
| `$template` | array | The template, `key` holds its id |
| `$vars` | array | Placeholder values |

```php
// Copy every customer email to an archive mailbox.
add_filter( 'communitydesk_email', function ( $email, $template ) {
	if ( 'customer' === $template['recipient'] ) {
		$email['headers'][] = 'Bcc: archive@example.com';
	}
	return $email;
}, 10, 2 );
```

### `communitydesk_email_sent` (action)

| Parameter | Type | |
| --- | --- | --- |
| `$sent` | bool | Whether `wp_mail` accepted it |
| `$email` | array | `to`, `subject`, `html`, `headers` |
| `$template` | array | |

---

## Support page

### `communitydesk_portal_before` and `communitydesk_portal_after` (actions)

Fire at the top and bottom of the `[communitydesk]` shortcode. Print notices, links or help articles.

### `communitydesk_portal_form_fields` (action)

Fires before the message box of the new ticket form. Print your inputs here and read them in `communitydesk_portal_ticket_data`. Input names must not clash with `name`, `email`, `subject`, `message`, `attachments` or `custom_fields`.

### `communitydesk_portal_ticket_data` (filter)

Filters a ticket submitted on the support page. Read your fields from the request, validate them and add them to the data. Return a `WP_Error` to reject the submission. Its message is shown to the visitor.

| Parameter | Type | |
| --- | --- | --- |
| `$data` | array or WP_Error | Ticket data for `communitydesk_create_ticket()` |
| `$request` | WP_REST_Request | The submitted form |

See the complete field example in [examples/communitydesk-example-addon](examples/communitydesk-example-addon/communitydesk-example-addon.php).

### `communitydesk_portal_ticket_after_thread` (action)

Fires below the conversation on the customer's ticket page.

| Parameter | Type | |
| --- | --- | --- |
| `$ticket` | object | Ticket row |

### `communitydesk_portal_can_view` (filter)

Whether a logged in visitor without the private link may open a ticket. By default only the requester can.

| Parameter | Type | |
| --- | --- | --- |
| `$allowed` | bool | |
| `$ticket` | object | Ticket row |
| `$user` | WP_User | Current user |

```php
// Let people from the same company see each other's tickets.
add_filter( 'communitydesk_portal_can_view', function ( $allowed, $ticket, $user ) {
	$domain = substr( strrchr( $user->user_email, '@' ), 1 );
	return $allowed || str_ends_with( $ticket->requester_email, '@' . $domain );
}, 10, 3 );
```

### `communitydesk_incoming_email` (filter)

An email from the connected mailbox before it is added to the help desk. Automatic emails and duplicates are already left out. Return false to ignore it.

| Parameter | Type | |
| --- | --- | --- |
| `$mail` | array | `from_email`, `from_name`, `subject`, `text`, `html`, `files` (each with `name`, `content` and `inline`), `headers` (lists keyed by lowercase name) and `email_id` |

```php
// Ignore emails about invoices.
add_filter( 'communitydesk_incoming_email', function ( $mail ) {
	return false === stripos( $mail['subject'], 'invoice' ) ? $mail : false;
} );
```

### `communitydesk_portal_statuses` (filter)

Status names customers see, for example `pending` is shown as "Awaiting your reply".

### `communitydesk_portal_url` (filter)

The private customer link of a ticket, used in emails and the admin app.

| Parameter | Type | |
| --- | --- | --- |
| `$url` | string | |
| `$ticket` | object | Ticket row |

---

## Admin app

### `communitydesk_admin_enqueue_scripts` (action)

Fires after the admin app assets load. Enqueue your scripts here with `cdesk-admin` as a dependency, then use the [JavaScript hooks](javascript-hooks.md).

```php
add_action( 'communitydesk_admin_enqueue_scripts', function () {
	wp_enqueue_script( 'myaddon-admin', plugins_url( 'admin.js', __FILE__ ), array( 'cdesk-admin' ), '1.0.0', true );
} );
```

### `communitydesk_admin_bootstrap` (filter)

Data the admin app loads at start. Whatever you add is available in JavaScript in `communitydesk.ready` and `window.communitydesk.bootstrap`.

### `communitydesk_ticket_query_args` (filter)

Arguments of the admin ticket list: `view`, `filters`, `search`, `page`, `per_page`, `order`.

### `communitydesk_ticket_query_where` (filter)

SQL conditions of the admin ticket list, joined with AND. The tickets table is aliased `t`. Prepare every value.

```php
// Hide tickets from internal test accounts.
add_filter( 'communitydesk_ticket_query_where', function ( $where ) {
	global $wpdb;
	$where[] = $wpdb->prepare( 't.requester_email NOT LIKE %s', '%@test.example.com' );
	return $where;
} );
```

---

## Files and branding

### `communitydesk_allowed_mimes` (filter)

File types customers and agents may attach, as WordPress mime types keyed by extension pattern.

```php
add_filter( 'communitydesk_allowed_mimes', function ( $mimes ) {
	$mimes['mp4'] = 'video/mp4';
	return $mimes;
} );
```

### `communitydesk_portal_mimes` (filter)

File types customers may attach on the support page. It starts from the Allowed file types setting, or from `communitydesk_allowed_mimes` when that is empty.

```php
add_filter( 'communitydesk_portal_mimes', function ( $mimes ) {
	unset( $mimes['zip'] );
	return $mimes;
} );
```

### `communitydesk_logo_url` (filter)

The logo used in the admin app, the support page and emails. Return an empty string for none.

---

## Plugin

### `communitydesk_loaded` (action)

Fires once CommunityDesk is loaded. Register your hooks here.

| Parameter | Type | |
| --- | --- | --- |
| `$plugin` | CommunityDesk\Plugin | |
