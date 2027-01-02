<?php
/**
 * Public PHP API for add-ons and themes.
 *
 * These functions are stable. Prefer them to the classes, whose methods may change.
 * Like WordPress core functions, they do not check the current user's capabilities:
 * check them yourself when you act on behalf of a visitor.
 *
 * Call them on or after the communitydesk_loaded action.
 *
 * @package CommunityDesk
 */

use CommunityDesk\Emails;
use CommunityDesk\Settings;
use CommunityDesk\Team;
use CommunityDesk\Tickets;

defined( 'ABSPATH' ) || exit;

/**
 * Find a ticket row by id or ticket key.
 *
 * @param int|string $ticket Ticket id or six character key.
 * @return object|null Raw row.
 */
function communitydesk_ticket_row( $ticket ) {
	if ( is_object( $ticket ) && isset( $ticket->id ) ) {
		return Tickets::get( (int) $ticket->id );
	}
	if ( is_int( $ticket ) ) {
		return Tickets::get( $ticket );
	}
	// Keys can be all digits, so a string is tried as a key first.
	$row = Tickets::get_by_key( strtoupper( (string) $ticket ) );
	return $row || ! ctype_digit( (string) $ticket ) ? $row : Tickets::get( (int) $ticket );
}

/**
 * Create a ticket. Sends the same emails as a ticket from the support portal.
 *
 * @param array $args {
 *     @type string $email         Requester email. Required.
 *     @type string $subject       Subject. Required.
 *     @type string $message       First message, HTML.
 *     @type string $name          Requester name.
 *     @type string $priority      low, medium, high or urgent.
 *     @type string $status        Status key.
 *     @type string $source        Source key, see communitydesk_sources. Default portal.
 *     @type int    $agent_id      Assigned agent.
 *     @type string $team_id       Team id.
 *     @type array  $tags          Tags.
 *     @type array  $custom_fields Values keyed by custom field key.
 *     @type array  $attachments   Files as array( name, url, size ).
 * }
 * @return array|WP_Error Ticket data.
 */
function communitydesk_create_ticket( $args ) {
	$ticket = Tickets::create( $args );
	return is_wp_error( $ticket ) ? $ticket : Tickets::format( $ticket );
}

/**
 * Get a ticket.
 *
 * @param int|string $ticket Ticket id or key.
 * @return array|null Ticket data.
 */
function communitydesk_get_ticket( $ticket ) {
	$row = communitydesk_ticket_row( $ticket );
	return $row ? Tickets::format( $row ) : null;
}

/**
 * Get tickets.
 *
 * @param array $args {
 *     @type string $requester_email Only tickets of this requester.
 *     @type string $status          Status key.
 *     @type string $folder          inbox, archive, spam or trash. Default inbox.
 *     @type int    $agent_id        Only tickets of this agent.
 *     @type int    $limit           Default 20, at most 100.
 *     @type int    $offset          Default 0.
 * }
 * @return array List of ticket data, newest activity first.
 */
function communitydesk_get_tickets( $args = array() ) {
	global $wpdb;
	$args  = wp_parse_args(
		$args,
		array(
			'requester_email' => '',
			'status'          => '',
			'folder'          => 'inbox',
			'agent_id'        => null,
			'limit'           => 20,
			'offset'          => 0,
		)
	);
	$where = array( '1=1' );
	if ( '' !== $args['requester_email'] ) {
		$where[] = $wpdb->prepare( 'requester_email = %s', $args['requester_email'] );
	}
	if ( '' !== $args['status'] ) {
		$where[] = $wpdb->prepare( 'status = %s', $args['status'] );
	}
	if ( '' !== $args['folder'] ) {
		$where[] = $wpdb->prepare( 'folder = %s', $args['folder'] );
	}
	if ( null !== $args['agent_id'] ) {
		$where[] = $wpdb->prepare( 'agent_id = %d', $args['agent_id'] );
	}
	$table = Tickets::table();
	$sql   = "SELECT * FROM $table WHERE " . implode( ' AND ', $where ) . ' ORDER BY last_message_at DESC LIMIT %d, %d';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare( $sql, max( 0, (int) $args['offset'] ), min( 100, max( 1, (int) $args['limit'] ) ) ) );
	return array_map( array( Tickets::class, 'format' ), $rows );
}

/**
 * Update a ticket. Changes are logged in the history and trigger the usual emails.
 *
 * @param int|string $ticket  Ticket id or key.
 * @param array      $changes Any of subject, status, priority, folder, agent_id, team_id,
 *                            language, tags, followers, cc, custom_fields, requester_name, requester_email.
 * @return array|WP_Error Ticket data.
 */
function communitydesk_update_ticket( $ticket, $changes ) {
	$row = communitydesk_ticket_row( $ticket );
	if ( ! $row ) {
		return new WP_Error( 'cdesk_missing', __( 'Ticket not found.', 'communitydesk' ) );
	}
	$updated = Tickets::update( $row->id, $changes );
	return is_wp_error( $updated ) ? $updated : Tickets::format( $updated );
}

/**
 * Add a message to a ticket.
 *
 * An agent reply or note is written by the current user, so set one with
 * wp_set_current_user() when you call this from cron or a webhook.
 *
 * @param int|string $ticket Ticket id or key.
 * @param string     $body   HTML body.
 * @param array      $args {
 *     @type string $type        customer, agent or note. Default agent.
 *     @type array  $attachments Files as array( name, url, size ).
 *     @type string $status      Status to set after an agent reply or note.
 * }
 * @return int|WP_Error Message id.
 */
function communitydesk_add_reply( $ticket, $body, $args = array() ) {
	$row = communitydesk_ticket_row( $ticket );
	if ( ! $row ) {
		return new WP_Error( 'cdesk_missing', __( 'Ticket not found.', 'communitydesk' ) );
	}
	$args = wp_parse_args(
		$args,
		array(
			'type'        => 'agent',
			'attachments' => array(),
			'status'      => '',
		)
	);
	return Tickets::reply( $row, $args['type'], $body, $args['attachments'], $args['status'] );
}

/**
 * Add a line to the ticket history, for example "Order 1234 was refunded".
 *
 * @param int|string $ticket Ticket id or key.
 * @param string     $text   Plain text, or HTML with <b> and <a>.
 * @return int|false Message id.
 */
function communitydesk_log_event( $ticket, $text ) {
	$row = communitydesk_ticket_row( $ticket );
	return $row ? Tickets::log_event( $row->id, wp_kses( $text, array( 'b' => array(), 'a' => array( 'href' => array() ) ) ), false ) : false;
}

/**
 * Get the messages of a ticket, oldest first.
 *
 * @param int|string $ticket      Ticket id or key.
 * @param bool       $public_only Leave out private notes and history events.
 * @return array
 */
function communitydesk_get_messages( $ticket, $public_only = false ) {
	$row = communitydesk_ticket_row( $ticket );
	return $row ? Tickets::messages( $row->id, $public_only ) : array();
}

/**
 * Delete a ticket and its messages for good.
 *
 * @param int|string $ticket Ticket id or key.
 * @return bool
 */
function communitydesk_delete_ticket( $ticket ) {
	$row = communitydesk_ticket_row( $ticket );
	return $row ? Tickets::delete( $row->id ) : false;
}

/**
 * The private customer link of a ticket.
 *
 * @param int|string $ticket Ticket id or key.
 * @return string Empty when the ticket does not exist.
 */
function communitydesk_get_portal_url( $ticket ) {
	$row = communitydesk_ticket_row( $ticket );
	return $row ? Tickets::portal_url( $row ) : '';
}

/**
 * Send an email template for a ticket, including templates registered with communitydesk_email_definitions.
 * Disabled templates are not sent.
 *
 * @param string     $key    Template key.
 * @param int|string $ticket Ticket id or key.
 * @param array      $to     Recipient emails. Empty sends to the requester.
 * @param array      $vars   Extra placeholder values, for example array( '{order_id}' => '1234' ).
 * @return bool Whether the email was sent.
 */
function communitydesk_send_template( $key, $ticket, $to = array(), $vars = array() ) {
	$row      = communitydesk_ticket_row( $ticket );
	$template = Emails::templates()[ $key ] ?? null;
	if ( ! $row || ! $template || ! $template['enabled'] ) {
		return false;
	}
	$to = $to ? (array) $to : array( $row->requester_email );
	return Emails::send( $to, $template, array_merge( Emails::vars( $row ), $vars ), array(), 'customer' === $template['recipient'] ? $row : null );
}

/**
 * Whether a user is a help desk member.
 *
 * @param int|null $user_id User id, null for the current user.
 * @return bool
 */
function communitydesk_is_agent( $user_id = null ) {
	return Team::is_agent( $user_id );
}

/**
 * Whether a user is a help desk admin.
 *
 * @param int|null $user_id User id, null for the current user.
 * @return bool
 */
function communitydesk_is_admin( $user_id = null ) {
	return null === $user_id ? current_user_can( Team::CAP_ADMIN ) : user_can( (int) $user_id, Team::CAP_ADMIN );
}

/**
 * Help desk members.
 *
 * @return array List of id, name, email, role, teams and auto_assign.
 */
function communitydesk_get_agents() {
	return Team::agents();
}

/**
 * Ticket statuses.
 *
 * @return array Labels keyed by status.
 */
function communitydesk_get_statuses() {
	return Settings::statuses();
}

/**
 * Ticket priorities.
 *
 * @return array Labels keyed by priority.
 */
function communitydesk_get_priorities() {
	return Settings::priorities();
}

/**
 * One general setting.
 *
 * @param string $key     Setting key, for example brand_name or accent_color.
 * @param mixed  $default Value when the key does not exist.
 * @return mixed
 */
function communitydesk_get_setting( $key, $default = null ) {
	$settings = Settings::get();
	return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
}
