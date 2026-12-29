# PHP API

Plain functions for your plugin or theme. They are the stable way to work with tickets, the classes in `includes/` are internal.

Call them on or after the `communitydesk_loaded` action. Check for the plugin when your code may run without it:

```php
if ( function_exists( 'communitydesk_create_ticket' ) ) {
	// CommunityDesk is active.
}
```

**Permissions.** These functions do not check capabilities, the same as `wp_insert_post()`. When you act for a visitor, check first:

```php
if ( ! communitydesk_is_agent() ) {
	wp_die( esc_html__( 'Not allowed.', 'myaddon' ) );
}
```

**Ticket references.** Every function that takes `$ticket` accepts the numeric id as an integer, the six character key as a string (`'X8BVXN'`) or a ticket row. A string is looked up as a key first.

**Return values.** Tickets come back as formatted arrays:

```php
array(
	'id'               => 42,
	'key'              => 'X8BVXN',
	'subject'          => 'Refund for my order',
	'requester'        => array( 'name' => 'Dana', 'email' => 'dana@example.com', 'initials' => 'DA', 'color' => '#2563eb' ),
	'agent'            => array( 'id' => 1, 'name' => 'Sam', 'email' => '...', 'role' => 'admin', ... ), // or null
	'team_id'          => 't1',
	'followers'        => array( 3, 5 ),
	'cc'               => array(),
	'status'           => 'open',
	'folder'           => 'inbox',
	'priority'         => 'medium',
	'source'           => 'portal',
	'language'         => 'English',
	'rating'           => '',
	'tags'             => array( 'refund' ),
	'custom_fields'    => array( 'order_number' => '1234' ),
	'has_attachments'  => false,
	'created_at'       => '2026-12-11T19:38:00Z',
	'last_message_at'  => '2026-12-11T19:38:00Z',
	'last_activity_at' => '2026-12-11T19:38:00Z',
	'portal_url'       => 'https://example.com/support/?cdesk_ticket=X8BVXN&cdesk_token=...',
)
```

`portal_url` contains the secret token. Only show it to the requester and agents.

---

## Tickets

### communitydesk_create_ticket

```php
communitydesk_create_ticket( array $args ): array|WP_Error
```

Creates a ticket and sends the same emails as a ticket from the support page. Auto assign applies when `source` is `portal` and no `agent_id` is given.

| Key | Type | |
| --- | --- | --- |
| `email` | string | Requester email. Required |
| `subject` | string | Required |
| `message` | string | First message, HTML |
| `name` | string | Requester name |
| `priority` | string | Default from the user role rules in Settings, otherwise `medium` |
| `status` | string | Default `open` |
| `source` | string | Default `portal`. Register your own with `communitydesk_sources` |
| `agent_id` | int | Assigned agent, must be a help desk member |
| `team_id` | string | Default from settings |
| `language` | string | Default from the site language |
| `tags` | array | |
| `custom_fields` | array | Keys of custom fields or `communitydesk_extra_fields` |
| `attachments` | array | Files as `array( 'name' => '', 'url' => '', 'size' => 0 )` |

```php
$ticket = communitydesk_create_ticket( array(
	'email'   => $order->get_billing_email(),
	'name'    => $order->get_formatted_billing_full_name(),
	'subject' => sprintf( 'Problem with order %s', $order->get_order_number() ),
	'message' => '<p>' . esc_html( $note ) . '</p>',
	'source'  => 'woocommerce',
	'tags'    => array( 'order' ),
) );

if ( is_wp_error( $ticket ) ) {
	error_log( $ticket->get_error_message() );
}
```

### communitydesk_get_ticket

```php
communitydesk_get_ticket( int|string|object $ticket ): array|null
```

### communitydesk_ticket_row

```php
communitydesk_ticket_row( int|string|object $ticket ): object|null
```

The raw database row, the same object hooks receive. Use it when you need a column the formatted array does not have.

### communitydesk_get_tickets

```php
communitydesk_get_tickets( array $args = array() ): array
```

Newest activity first.

| Key | Default | |
| --- | --- | --- |
| `requester_email` | `''` | Only tickets of this requester |
| `status` | `''` | Status key |
| `folder` | `'inbox'` | `inbox`, `archive`, `spam`, `trash`, or `''` for all |
| `agent_id` | `null` | Only tickets of this agent, `0` for unassigned |
| `limit` | `20` | At most 100 |
| `offset` | `0` | |

```php
$open = communitydesk_get_tickets( array( 'requester_email' => $user->user_email, 'status' => 'open' ) );
```

### communitydesk_update_ticket

```php
communitydesk_update_ticket( int|string|object $ticket, array $changes ): array|WP_Error
```

Changes are written to the ticket history as the current user and trigger the usual emails, for example the solved email.

| Key | |
| --- | --- |
| `subject` | |
| `status`, `priority`, `folder` | Must be a known key |
| `agent_id` | `0` to unassign |
| `team_id`, `language` | |
| `tags` | Array, replaces all tags |
| `followers` | Array of user ids, replaces all followers |
| `cc` | Array of emails |
| `custom_fields` | Array, replaces all values. Merge with the current ones to keep them |
| `rating` | `good`, `bad` or `''` |
| `requester_name`, `requester_email` | |

```php
$ticket = communitydesk_get_ticket( 'X8BVXN' );
communitydesk_update_ticket( $ticket['id'], array(
	'priority' => 'urgent',
	'tags'     => array_merge( $ticket['tags'], array( 'vip' ) ),
) );
```

### communitydesk_add_reply

```php
communitydesk_add_reply( int|string|object $ticket, string $body, array $args = array() ): int|WP_Error
```

Returns the message id. Agent replies email the requester, notes email the followers, customer replies reopen the ticket and notify the team.

| Key | Default | |
| --- | --- | --- |
| `type` | `'agent'` | `agent`, `note` or `customer` |
| `attachments` | `array()` | Files as `array( 'name', 'url', 'size' )` |
| `status` | `''` | Status to set after an agent reply or note |

Agent replies and notes are written by the current user. From cron jobs and webhooks, set one first:

```php
wp_set_current_user( $bot_user_id );
communitydesk_add_reply( $ticket_id, '<p>Your refund was processed.</p>', array( 'status' => 'solved' ) );
```

### communitydesk_log_event

```php
communitydesk_log_event( int|string|object $ticket, string $text ): int|false
```

Adds a line to the ticket history, visible to agents only. Allows `<b>` and `<a href>`.

```php
communitydesk_log_event( $ticket_id, 'Order <b>1234</b> was refunded' );
```

### communitydesk_get_messages

```php
communitydesk_get_messages( int|string|object $ticket, bool $public_only = false ): array
```

Oldest first. With `$public_only`, private notes and history events are left out. Each message has `id`, `type`, `body`, `author_id`, `author_name`, `author_email`, `attachments` and `created_at`.

### communitydesk_delete_ticket

```php
communitydesk_delete_ticket( int|string|object $ticket ): bool
```

Deletes the ticket and its messages for good. To move it to the trash instead, use `communitydesk_update_ticket( $id, array( 'folder' => 'trash' ) )`.

### communitydesk_get_portal_url

```php
communitydesk_get_portal_url( int|string|object $ticket ): string
```

The private customer link. Empty when the ticket does not exist.

---

## Emails

### communitydesk_send_template

```php
communitydesk_send_template( string $key, int|string|object $ticket, array $to = array(), array $vars = array() ): bool
```

Sends any template, including your own from `communitydesk_email_definitions`. Disabled templates are not sent. With an empty `$to`, it goes to the requester.

```php
communitydesk_send_template( 'myaddon_follow_up', $ticket_id, array(), array( '{order_number}' => '1234' ) );
```

---

## Team and settings

| Function | Returns |
| --- | --- |
| `communitydesk_is_agent( $user_id = null )` | Whether the user is a help desk member. `null` means the current user |
| `communitydesk_is_admin( $user_id = null )` | Whether the user is a help desk admin |
| `communitydesk_get_agents()` | Members with `id`, `name`, `public_name` (the name customers see), `email`, `initials`, `color`, `role`, `teams`, `auto_assign` |
| `communitydesk_get_statuses()` | Status labels keyed by status |
| `communitydesk_get_priorities()` | Priority labels keyed by priority |
| `communitydesk_get_setting( $key, $default = null )` | One general setting |

Setting keys: `brand_name`, `from_name`, `from_email`, `portal_page`, `notify_agents`, `default_team`, `per_page`, `max_upload_mb` (agents), `portal_uploads`, `portal_file_types` (comma separated extensions, empty for the default list), `portal_max_files`, `portal_max_mb`, `delete_data`, and the branding keys in [white-label.md](white-label.md).
