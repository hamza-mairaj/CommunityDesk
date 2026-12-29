<?php
/**
 * Public REST API for the support form and the customer portal.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Routes open to visitors. The form is protected by a honeypot and a rate
 * limit. Portal routes are authorized by the ticket's secret token.
 */
class Rest_Public {

	const NS            = 'communitydesk/v1';
	const MAX_PER_HOUR  = 10;

	/**
	 * Hook route registration.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Register routes.
	 */
	public function routes() {
		$key = array(
			'key'   => array(
				'type'     => 'string',
				'required' => true,
			),
			'token' => array(
				'type'     => 'string',
				'required' => true,
			),
		);

		// Public routes. Access is checked inside each callback.
		register_rest_route(
			self::NS,
			'/public/tickets',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/public/tickets/(?P<key>[A-Za-z0-9]+)/reply',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reply' ),
				'permission_callback' => '__return_true',
				'args'                => $key,
			)
		);
		register_rest_route(
			self::NS,
			'/public/access',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'access' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/public/tickets/(?P<key>[A-Za-z0-9]+)/solve',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'solve' ),
				'permission_callback' => '__return_true',
				'args'                => $key,
			)
		);
		register_rest_route(
			self::NS,
			'/public/tickets/(?P<key>[A-Za-z0-9]+)/rate',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rate' ),
				'permission_callback' => '__return_true',
				'args'                => $key,
			)
		);
		// POST keeps the secret token out of server logs.
		register_rest_route(
			self::NS,
			'/public/tickets/(?P<key>[A-Za-z0-9]+)/updates',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'updates' ),
				'permission_callback' => '__return_true',
				'args'                => $key,
			)
		);
	}

	/**
	 * Check an open ticket page for new replies. Cheap when nothing changed:
	 * the conversation is only rendered and sent when there is something new.
	 *
	 * @param \WP_REST_Request $request Request with token and last, the newest message id on the page.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function updates( $request ) {
		$ticket = $this->authorized_ticket( $request );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		$last = Frontend::last_message_id( $ticket );
		$data = array(
			'changed' => $last !== absint( $request->get_param( 'last' ) ),
			'last'    => $last,
			'status'  => $ticket->status,
		);
		if ( $data['changed'] ) {
			$data['html'] = ( new Frontend() )->thread_html( $ticket );
		}
		return rest_ensure_response( $data );
	}

	/**
	 * Create a ticket from the public form.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create( $request ) {
		// Bots fill the hidden field. Pretend it worked.
		if ( '' !== (string) $request->get_param( 'cdesk_website' ) ) {
			return rest_ensure_response( array( 'ok' => true ) );
		}
		if ( ! $this->within_rate_limit() ) {
			return new \WP_Error( 'cdesk_rate_limit', __( 'Too many requests. Please try again later.', 'communitydesk' ), array( 'status' => 429 ) );
		}

		$message = sanitize_textarea_field( (string) $request->get_param( 'message' ) );
		if ( '' === trim( $message ) ) {
			return new \WP_Error( 'cdesk_message', __( 'Please write a message.', 'communitydesk' ), array( 'status' => 400 ) );
		}

		$values = (array) $request->get_param( 'custom_fields' );
		foreach ( Settings::custom_fields() as $field ) {
			if ( $field['on_form'] && $field['required'] && '' === trim( (string) ( $values[ $field['key'] ] ?? '' ) ) ) {
				/* translators: %s: field label */
				return new \WP_Error( 'cdesk_field', sprintf( __( '%s is required.', 'communitydesk' ), $field['label'] ), array( 'status' => 400 ) );
			}
		}
		// Only fields shown on the form can be set by visitors.
		$form_keys = wp_list_pluck( wp_list_filter( Settings::custom_fields(), array( 'on_form' => 1 ) ), 'key' );
		$values    = array_intersect_key( $values, array_flip( $form_keys ) );

		$attachments = Uploads::from_request( $request, 'attachments', true );
		if ( is_wp_error( $attachments ) ) {
			return $attachments;
		}

		$data = array(
			'subject'       => $request->get_param( 'subject' ),
			'name'          => $request->get_param( 'name' ),
			'email'         => $request->get_param( 'email' ),
			'message'       => Util::text_to_html( $message ),
			'attachments'   => $attachments,
			'source'        => 'portal',
			'custom_fields' => $values,
		);

		/**
		 * Filters a ticket submitted on the support portal. Read your own form fields from the
		 * request, validate them and add them to the data. Return a WP_Error to reject the
		 * submission, its message is shown to the visitor.
		 *
		 * @param array|\WP_Error  $data    Ticket data for communitydesk_create_ticket().
		 * @param \WP_REST_Request $request The submitted form.
		 */
		$data = apply_filters( 'communitydesk_portal_ticket_data', $data, $request );
		if ( is_wp_error( $data ) ) {
			$data->add_data( array( 'status' => 400 ) );
			return $data;
		}
		$ticket = Tickets::create( $data );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		return rest_ensure_response(
			array(
				'ok'  => true,
				// Never the private link. It goes to the mailbox, because the form does not prove who owns it.
				'key' => $ticket->ticket_key,
			)
		);
	}

	/**
	 * Customer reply from the portal.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reply( $request ) {
		$ticket = $this->authorized_ticket( $request );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		if ( 'spam' === $ticket->folder ) {
			return rest_ensure_response( array( 'ok' => true ) );
		}
		if ( ! $this->within_rate_limit() ) {
			return new \WP_Error( 'cdesk_rate_limit', __( 'Too many requests. Please try again later.', 'communitydesk' ), array( 'status' => 429 ) );
		}
		$attachments = Uploads::from_request( $request, 'attachments', true );
		if ( is_wp_error( $attachments ) ) {
			return $attachments;
		}
		$result = Tickets::reply( $ticket, 'customer', Util::text_to_html( (string) $request->get_param( 'message' ) ), $attachments );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * Email the visitor links to their tickets. The answer is the same whether
	 * or not tickets exist, so it cannot be used to discover email addresses.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function access( $request ) {
		global $wpdb;
		if ( '' !== (string) $request->get_param( 'cdesk_website' ) ) {
			return rest_ensure_response( array( 'ok' => true ) );
		}
		$email = sanitize_email( (string) $request->get_param( 'email' ) );
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'communitydesk_email', __( 'Please enter a valid email address.', 'communitydesk' ), array( 'status' => 400 ) );
		}
		if ( ! $this->within_rate_limit() ) {
			return new \WP_Error( 'cdesk_rate_limit', __( 'Too many requests. Please try again later.', 'communitydesk' ), array( 'status' => 429 ) );
		}
		$table   = Tickets::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$tickets = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE requester_email = %s AND folder IN ('inbox','archive') ORDER BY last_message_at DESC LIMIT 25", $email ) );
		Emails::send_ticket_links( $email, $tickets );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * The requester marks the ticket as solved.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function solve( $request ) {
		$ticket = $this->authorized_ticket( $request );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		if ( in_array( $ticket->status, array( 'solved', 'closed' ), true ) ) {
			return rest_ensure_response( array( 'ok' => true ) );
		}
		Tickets::update( $ticket->id, array( 'status' => 'solved' ), false, false );
		Tickets::log_event( $ticket->id, __( 'The requester marked the ticket as solved', 'communitydesk' ), false );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * Customer rating.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rate( $request ) {
		$ticket = $this->authorized_ticket( $request );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		$rating = $request->get_param( 'rating' );
		if ( ! in_array( $rating, array( 'good', 'bad' ), true ) ) {
			return new \WP_Error( 'cdesk_rating', __( 'Invalid rating.', 'communitydesk' ), array( 'status' => 400 ) );
		}
		if ( $rating === $ticket->rating ) {
			return rest_ensure_response( array( 'ok' => true ) );
		}
		if ( ! $this->within_rate_limit() ) {
			return new \WP_Error( 'cdesk_rate_limit', __( 'Too many requests. Please try again later.', 'communitydesk' ), array( 'status' => 429 ) );
		}
		Tickets::update( $ticket->id, array( 'rating' => $rating ), false );
		/* translators: %s: Good or Bad */
		Tickets::log_event( $ticket->id, sprintf( __( 'The requester rated the support %s', 'communitydesk' ), '<b>' . ( 'good' === $rating ? esc_html__( 'Good', 'communitydesk' ) : esc_html__( 'Bad', 'communitydesk' ) ) . '</b>' ), false );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * Ticket matching key and token.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return object|\WP_Error
	 */
	private function authorized_ticket( $request ) {
		$ticket = Tickets::get_by_key( (string) $request['key'] );
		if ( ! Tickets::check_token( $ticket, (string) $request->get_param( 'token' ) ) || 'trash' === $ticket->folder ) {
			return new \WP_Error( 'cdesk_forbidden', __( 'This ticket link is not valid.', 'communitydesk' ), array( 'status' => 403 ) );
		}
		return $ticket;
	}

	/**
	 * Allow a limited number of public submissions per visitor per hour.
	 *
	 * @return bool
	 */
	public static function within_rate_limit() {
		$key   = 'cdesk_rl_' . Util::visitor_hash();
		$count = (int) get_transient( $key );
		if ( $count >= self::MAX_PER_HOUR ) {
			return false;
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		return true;
	}
}
