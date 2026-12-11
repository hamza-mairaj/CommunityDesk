<?php
/**
 * Plugin Name: CommunityDesk Example Add-on
 * Description: Shows the CommunityDesk hooks and APIs in action. Copy it as a starting point.
 * Version:     1.0.0
 * Requires Plugins: communitydesk
 * License:     GPL-2.0-or-later
 *
 * @package CommunityDeskExample
 */

defined( 'ABSPATH' ) || exit;

add_action( 'communitydesk_loaded', 'myaddon_init' );

/**
 * Register everything once CommunityDesk is loaded.
 */
function myaddon_init() {
	// 1. Add an "Order number" field to the support form and store it on the ticket.
	add_filter( 'communitydesk_extra_fields', 'myaddon_fields' );
	add_action( 'communitydesk_portal_form_fields', 'myaddon_order_field' );
	add_filter( 'communitydesk_portal_ticket_data', 'myaddon_read_order_field', 10, 2 );

	// 2. Tag every ticket that mentions a refund.
	add_action( 'communitydesk_ticket_created', 'myaddon_tag_refunds' );

	// 3. Add an {order_number} placeholder to the email templates.
	add_filter( 'communitydesk_email_placeholders', 'myaddon_placeholders' );
	add_filter( 'communitydesk_email_vars', 'myaddon_email_vars', 10, 2 );

	// 4. Load the admin script.
	add_action( 'communitydesk_admin_enqueue_scripts', 'myaddon_admin_script' );
}

/**
 * Store an order number on tickets.
 *
 * @param array $fields Field definitions.
 * @return array
 */
function myaddon_fields( $fields ) {
	$fields[] = array(
		'key'  => 'order_number',
		'type' => 'text',
	);
	return $fields;
}

/**
 * Print the extra field on the new ticket form.
 */
function myaddon_order_field() {
	echo '<label>' . esc_html__( 'Order number', 'myaddon' ) . '<input type="text" name="myaddon_order" maxlength="20"></label>';
}

/**
 * Validate the field and store it on the ticket.
 *
 * @param array|WP_Error   $data    Ticket data.
 * @param WP_REST_Request $request Submitted form.
 * @return array|WP_Error
 */
function myaddon_read_order_field( $data, $request ) {
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	$order = sanitize_text_field( (string) $request->get_param( 'myaddon_order' ) );
	if ( '' !== $order && ! ctype_digit( $order ) ) {
		return new WP_Error( 'myaddon_order', __( 'The order number can only contain digits.', 'myaddon' ) );
	}
	$data['custom_fields']['order_number'] = $order;
	return $data;
}

/**
 * Tag refund requests.
 *
 * @param object $ticket Ticket row.
 */
function myaddon_tag_refunds( $ticket ) {
	if ( false !== stripos( $ticket->subject, 'refund' ) ) {
		$current = communitydesk_get_ticket( $ticket->id );
		communitydesk_update_ticket( $ticket->id, array( 'tags' => array_merge( $current['tags'], array( 'refund' ) ) ) );
	}
}

/**
 * List the placeholder in the template editor.
 *
 * @param array $placeholders Placeholders.
 * @return array
 */
function myaddon_placeholders( $placeholders ) {
	$placeholders['{order_number}'] = __( 'Order number from the support form', 'myaddon' );
	return $placeholders;
}

/**
 * Fill the placeholder.
 *
 * @param array  $vars   Values.
 * @param object $ticket Ticket row.
 * @return array
 */
function myaddon_email_vars( $vars, $ticket ) {
	$fields                 = json_decode( (string) $ticket->custom_fields, true );
	$vars['{order_number}'] = $fields['order_number'] ?? '';
	return $vars;
}

/**
 * Enqueue the admin add-on script after the help desk app.
 */
function myaddon_admin_script() {
	wp_enqueue_script( 'myaddon-admin', plugins_url( 'admin.js', __FILE__ ), array( 'cdesk-admin' ), '1.0.0', true );
}
