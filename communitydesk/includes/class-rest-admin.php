<?php
/**
 * REST API used by the admin app.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Routes for team members. Ticket routes need the agent capability,
 * configuration routes need the help desk admin capability.
 * Requests are authenticated with the wp_rest cookie nonce.
 */
class Rest_Admin {

	const NS = 'communitydesk/v1';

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
		$agent = array( $this, 'can_agent' );
		$admin = array( $this, 'can_admin' );
		$id    = array(
			'id' => array(
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);

		$this->route( '/bootstrap', 'GET', 'bootstrap', $agent );
		$this->route( '/counts', 'GET', 'counts', $agent );
		$this->route( '/users', 'GET', 'search_users', $agent );
		$this->route( '/activity', 'GET', 'activity', $agent );
		$this->route( '/tickets', 'GET', 'list_tickets', $agent );
		$this->route( '/tickets', 'POST', 'create_ticket', $agent );
		$this->route( '/tickets/bulk', 'POST', 'bulk', $agent );
		$this->route( '/tickets/(?P<id>\d+)', 'GET', 'get_ticket', $agent, $id );
		$this->route( '/tickets/(?P<id>\d+)', 'POST', 'update_ticket', $agent, $id );
		$this->route( '/tickets/(?P<id>\d+)', 'DELETE', 'delete_ticket', $agent, $id );
		$this->route( '/tickets/(?P<id>\d+)/messages', 'POST', 'add_message', $agent, $id );
		$this->route( '/tickets/(?P<id>\d+)/merge', 'POST', 'merge', $agent, $id );
		$this->route( '/messages/(?P<id>\d+)/approve', 'POST', 'approve_email', $agent, $id );
		$this->route( '/messages/(?P<id>\d+)', 'DELETE', 'discard_email', $agent, $id );
		$this->route( '/views', 'POST', 'save_views', $agent );
		$this->route( '/me', 'GET', 'my_settings', $agent );
		$this->route( '/me', 'POST', 'save_my_settings', $agent );
		$this->route( '/me/mcp', 'GET', 'my_mcp', $agent );
		$this->route( '/me/mcp', 'POST', 'connect_mcp', $agent );
		$this->route( '/me/mcp', 'DELETE', 'revoke_my_mcp', $agent );
		$this->route( '/members/(?P<id>\d+)/mcp', 'DELETE', 'revoke_member_mcp', $admin, $id );
		$this->route( '/uploads', 'POST', 'upload', $agent );

		$this->route( '/canned', 'POST', 'save_canned', $admin );
		$this->route( '/custom-fields', 'POST', 'save_custom_fields', $admin );
		$this->route( '/settings', 'POST', 'save_settings', $admin );
		$this->route( '/mailbox', 'GET', 'mailbox', $admin );
		$this->route( '/mailbox', 'POST', 'save_mailbox', $admin );
		$this->route( '/mailbox', 'DELETE', 'disconnect_mailbox', $admin );
		$this->route( '/mailbox/check', 'POST', 'check_mailbox', $admin );
		$this->route( '/teams', 'POST', 'save_teams', $admin );
		$this->route( '/members', 'GET', 'members', $admin );
		$this->route( '/members', 'POST', 'add_member', $admin );
		$this->route( '/members/(?P<id>\d+)', 'POST', 'update_member', $admin, $id );
		$this->route( '/members/(?P<id>\d+)', 'DELETE', 'remove_member', $admin, $id );
		$this->route( '/emails', 'GET', 'get_emails', $admin );
		$this->route( '/emails/(?P<key>[a-z_]+)', 'POST', 'save_email', $admin );
		$this->route( '/emails/(?P<key>[a-z_]+)/preview', 'POST', 'preview_email', $admin );
		$this->route( '/emails/(?P<key>[a-z_]+)/test', 'POST', 'test_email', $admin );
	}

	/**
	 * Register one route.
	 *
	 * @param string   $path       Path.
	 * @param string   $method     HTTP method.
	 * @param string   $callback   Method name.
	 * @param callable $permission Permission callback.
	 * @param array    $args       Args.
	 */
	private function route( $path, $method, $callback, $permission, $args = array() ) {
		register_rest_route(
			self::NS,
			$path,
			array(
				'methods'             => $method,
				'callback'            => array( $this, $callback ),
				'permission_callback' => $permission,
				'args'                => $args,
			),
			false
		);
	}

	/**
	 * Agent check.
	 *
	 * @return bool
	 */
	public function can_agent() {
		return current_user_can( Team::CAP_AGENT );
	}

	/**
	 * Admin check.
	 *
	 * @return bool
	 */
	public function can_admin() {
		return current_user_can( Team::CAP_ADMIN );
	}

	/**
	 * Ticket from the request or an error.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return object|\WP_Error
	 */
	private function ticket( $request ) {
		$ticket = Tickets::get( (int) $request['id'] );
		return $ticket ? $ticket : new \WP_Error( 'cdesk_missing', __( 'Ticket not found.', 'communitydesk' ), array( 'status' => 404 ) );
	}

	/* ---------------------------------------------------------------- */
	/* Tickets                                                          */
	/* ---------------------------------------------------------------- */

	/**
	 * Everything the app needs on load.
	 *
	 * @return \WP_REST_Response
	 */
	public function bootstrap() {
		$is_admin = current_user_can( Team::CAP_ADMIN );
		$data     = array(
			'me'            => Team::format( wp_get_current_user() ),
			'is_admin'      => $is_admin,
			'agents'        => Team::agents(),
			'teams'         => Settings::teams(),
			'views'         => Settings::views(),
			'canned'        => Settings::canned(),
			'custom_fields' => Settings::custom_fields(),
			'statuses'      => Settings::statuses(),
			'branding'      => array(
				'product_name' => Branding::product_name(),
				'logo_url'     => Branding::logo_url(),
				'can_plugins'  => current_user_can( 'activate_plugins' ),
			),
			'priorities'    => Settings::priorities(),
			'counts'        => Ticket_Query::counts(),
			'per_page'      => (int) Settings::get()['per_page'],
			'max_upload_mb' => (int) Settings::get()['max_upload_mb'],
		);
		if ( $is_admin ) {
			$data['settings']     = Settings::get();
			$data['portal_url']   = Settings::get()['portal_page'] ? get_permalink( Settings::get()['portal_page'] ) : '';
			$data['placeholders'] = Emails::placeholders();
			$data['roles']        = Settings::roles();
			$data['mailbox']      = Mailbox::summary();
			$data['pages']        = array_map(
				function ( $page ) {
					return array(
						'id'    => $page->ID,
						'title' => $page->post_title,
					);
				},
				get_pages()
			);
		}

		/**
		 * Filters the data the admin app loads at start, available in JavaScript as the
		 * bootstrap argument of the communitydesk.ready action. Use it to pass data to admin add-ons.
		 *
		 * @param array $data Bootstrap data.
		 */
		return rest_ensure_response( apply_filters( 'communitydesk_admin_bootstrap', $data ) );
	}

	/**
	 * Sidebar counts.
	 *
	 * @return \WP_REST_Response
	 */
	public function counts() {
		return rest_ensure_response( Ticket_Query::counts() );
	}

	/**
	 * Find WordPress users for the requester of a new ticket. Needs two letters and returns
	 * few users with only their name and email, so it does not hand out the whole user list.
	 *
	 * @param \WP_REST_Request $request Request with search.
	 * @return \WP_REST_Response
	 */
	public function search_users( $request ) {
		$search = trim( sanitize_text_field( (string) $request->get_param( 'search' ) ), " *\t" );
		$users  = mb_strlen( $search ) < 2 ? array() : get_users(
			array(
				'search'         => '*' . $search . '*',
				'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
				'orderby'        => 'display_name',
				'number'         => 8,
				'fields'         => array( 'display_name', 'user_email' ),
			)
		);
		return rest_ensure_response(
			array_map(
				function ( $user ) {
					return array(
						'name'  => $user->display_name,
						'email' => $user->user_email,
					);
				},
				$users
			)
		);
	}

	/**
	 * What changed since the admin app last looked. The newest message id is the marker:
	 * every reply, note and history event adds a message, so it moves on any change.
	 * When nothing changed this is a single cheap query.
	 *
	 * @param \WP_REST_Request $request Request with since, the last marker seen.
	 * @return \WP_REST_Response
	 */
	public function activity( $request ) {
		global $wpdb;
		$messages = Tickets::messages_table();
		$tickets  = Tickets::table();
		$since    = absint( $request->get_param( 'since' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$marker = (int) $wpdb->get_var( "SELECT MAX(id) FROM $messages" );
		if ( ! $since || $marker === $since ) {
			return rest_ensure_response( array( 'marker' => $marker ) );
		}

		// New customer messages. One with no earlier conversation means a new ticket.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT m.id, m.ticket_id, m.author_name, t.ticket_key, t.subject, t.folder,
					NOT EXISTS ( SELECT 1 FROM $messages f WHERE f.ticket_id = m.ticket_id AND f.id < m.id AND f.type IN ('customer','agent') ) AS is_first
				FROM $messages m JOIN $tickets t ON t.id = m.ticket_id
				WHERE m.id > %d AND m.type = 'customer' AND t.folder IN ('inbox','archive')
				ORDER BY m.id DESC LIMIT 10",
				$since
			)
		);
		$changed = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT ticket_id FROM $messages WHERE id > %d", $since ) ) );
		// phpcs:enable

		return rest_ensure_response(
			array(
				'marker'  => $marker,
				'changed' => $changed,
				'counts'  => Ticket_Query::counts(),
				'events'  => array_map(
					function ( $row ) {
						return array(
							'type'      => $row->is_first ? 'ticket' : 'reply',
							'ticket_id' => (int) $row->ticket_id,
							'key'       => $row->ticket_key,
							'subject'   => $row->subject,
							'author'    => $row->author_name,
						);
					},
					$rows
				),
			)
		);
	}

	/**
	 * Ticket list.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function list_tickets( $request ) {
		$filters = json_decode( (string) $request->get_param( 'filters' ), true );
		return rest_ensure_response(
			Ticket_Query::run(
				array(
					'view'     => sanitize_text_field( (string) $request->get_param( 'view' ) ),
					'filters'  => is_array( $filters ) ? $filters : array(),
					'search'   => sanitize_text_field( (string) $request->get_param( 'search' ) ),
					'page'     => absint( $request->get_param( 'page' ) ),
					'per_page' => absint( $request->get_param( 'per_page' ) ? $request->get_param( 'per_page' ) : Settings::get()['per_page'] ),
					'order'    => in_array( $request->get_param( 'order' ), Ticket_Query::ORDERS, true ) ? $request->get_param( 'order' ) : 'desc',
				)
			)
		);
	}

	/**
	 * Create a ticket from the admin.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_ticket( $request ) {
		$attachments = Uploads::from_request( $request );
		if ( is_wp_error( $attachments ) ) {
			return $attachments;
		}
		$ticket = Tickets::create(
			array(
				'subject'       => $request->get_param( 'subject' ),
				'name'          => $request->get_param( 'name' ),
				'email'         => $request->get_param( 'email' ),
				'message'       => (string) $request->get_param( 'message' ),
				'attachments'   => $attachments,
				'priority'      => sanitize_key( (string) $request->get_param( 'priority' ) ),
				'status'        => sanitize_key( (string) $request->get_param( 'status' ) ),
				'agent_id'      => absint( $request->get_param( 'agent_id' ) ),
				'team_id'       => sanitize_key( (string) $request->get_param( 'team_id' ) ),
				'source'        => 'admin',
				'as_agent'      => (bool) $request->get_param( 'as_agent' ),
				'custom_fields' => (array) json_decode( (string) $request->get_param( 'custom_fields' ), true ),
			)
		);
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		return rest_ensure_response( Tickets::format( $ticket ) );
	}

	/**
	 * One ticket with messages and related tickets.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_ticket( $request ) {
		$ticket = $this->ticket( $request );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		return rest_ensure_response(
			array(
				'ticket'            => Tickets::format( $ticket ),
				'messages'          => Tickets::messages( $ticket->id ),
				'requester_tickets' => Ticket_Query::requester_tickets( $ticket ),
				'similar'           => Ticket_Query::similar( $ticket ),
			)
		);
	}

	/**
	 * Update ticket fields.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_ticket( $request ) {
		$ticket = $this->ticket( $request );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		$allowed = array( 'subject', 'status', 'priority', 'folder', 'agent_id', 'team_id', 'tags', 'followers', 'cc', 'custom_fields', 'language', 'rating', 'requester_name', 'requester_email' );
		$changes = array_intersect_key( (array) $request->get_json_params(), array_flip( $allowed ) );
		$updated = Tickets::update( $ticket->id, $changes );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		return $this->get_ticket( $request );
	}

	/**
	 * Delete a ticket for good. Only tickets in the trash or spam.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_ticket( $request ) {
		$ticket = $this->ticket( $request );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		if ( ! in_array( $ticket->folder, array( 'trash', 'spam' ), true ) ) {
			return new \WP_Error( 'cdesk_delete', __( 'Move the ticket to the trash first.', 'communitydesk' ), array( 'status' => 400 ) );
		}
		Tickets::delete( $ticket->id );
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * Add a reply or private note.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function add_message( $request ) {
		$ticket = $this->ticket( $request );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		$attachments = Uploads::from_request( $request );
		if ( is_wp_error( $attachments ) ) {
			return $attachments;
		}
		$type   = 'note' === $request->get_param( 'type' ) ? 'note' : 'agent';
		$status = sanitize_key( (string) $request->get_param( 'status' ) );
		$result = Tickets::reply( $ticket, $type, (string) $request->get_param( 'body' ), $attachments, $status );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $this->get_ticket( $request );
	}

	/**
	 * Accept an email that waits for approval.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function approve_email( $request ) {
		return $this->after_email( Tickets::approve_email( (int) $request['id'] ) );
	}

	/**
	 * Delete an email that waits for approval.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function discard_email( $request ) {
		return $this->after_email( Tickets::discard_email( (int) $request['id'] ) );
	}

	/**
	 * The ticket after an email was approved or deleted.
	 *
	 * @param object|\WP_Error $ticket Ticket row.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function after_email( $ticket ) {
		return is_wp_error( $ticket ) ? $ticket : $this->get_ticket( array( 'id' => $ticket->id ) );
	}

	/**
	 * Merge this ticket into another.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function merge( $request ) {
		$target = Tickets::merge( (int) $request['id'], absint( $request->get_param( 'target' ) ) );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		return rest_ensure_response( array( 'id' => (int) $target->id ) );
	}

	/**
	 * Apply one change to many tickets.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function bulk( $request ) {
		$ids    = array_slice( array_filter( array_map( 'absint', (array) $request->get_param( 'ids' ) ) ), 0, 200 );
		$action = sanitize_key( (string) $request->get_param( 'action' ) );
		$value  = sanitize_text_field( (string) $request->get_param( 'value' ) );
		$fields = array(
			'status'   => 'status',
			'folder'   => 'folder',
			'agent'    => 'agent_id',
			'priority' => 'priority',
		);
		foreach ( $ids as $ticket_id ) {
			if ( 'delete' === $action ) {
				$ticket = Tickets::get( $ticket_id );
				if ( $ticket && in_array( $ticket->folder, array( 'trash', 'spam' ), true ) ) {
					Tickets::delete( $ticket_id );
				}
			} elseif ( isset( $fields[ $action ] ) ) {
				$change = 'agent' === $action ? absint( 'me' === $value ? get_current_user_id() : $value ) : $value;
				Tickets::update( $ticket_id, array( $fields[ $action ] => $change ) );
			}
		}
		return rest_ensure_response( array( 'updated' => count( $ids ) ) );
	}

	/**
	 * Upload files, used for images placed inside a message.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function upload( $request ) {
		$files = Uploads::from_request( $request, 'file' );
		return is_wp_error( $files ) ? $files : rest_ensure_response( $files );
	}

	/**
	 * Save ticket views.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save_views( $request ) {
		update_option( 'cdesk_views', Settings::sanitize_views( $request->get_param( 'views' ) ) );
		return rest_ensure_response(
			array(
				'views'  => Settings::views(),
				'counts' => Ticket_Query::counts(),
			)
		);
	}

	/* ---------------------------------------------------------------- */
	/* Configuration                                                    */
	/* ---------------------------------------------------------------- */

	/**
	 * Save canned replies.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save_canned( $request ) {
		update_option( 'cdesk_canned', Settings::sanitize_canned( $request->get_param( 'canned' ) ) );
		return rest_ensure_response( Settings::canned() );
	}

	/**
	 * Save custom field definitions.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save_custom_fields( $request ) {
		update_option( 'cdesk_custom_fields', Settings::sanitize_custom_fields( $request->get_param( 'fields' ) ) );
		return rest_ensure_response( Settings::custom_fields() );
	}

	/**
	 * Save general settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save_settings( $request ) {
		Settings::update( Settings::sanitize_settings( $request->get_param( 'settings' ) ) );
		return rest_ensure_response( Settings::get() );
	}

	/**
	 * The connected mailbox, without its password.
	 *
	 * @return \WP_REST_Response
	 */
	public function mailbox() {
		return rest_ensure_response( Mailbox::summary() );
	}

	/**
	 * Connect a mailbox. Without an address, only the password or new_tickets changes.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_mailbox( $request ) {
		if ( null === $request->get_param( 'address' ) && null !== $request->get_param( 'password' ) ) {
			$result = Mailbox::set_password( (string) $request->get_param( 'password' ) );
			return is_wp_error( $result ) ? $result : $this->mailbox();
		}
		if ( null === $request->get_param( 'address' ) ) {
			Mailbox::set_new_tickets( (bool) $request->get_param( 'new_tickets' ) );
			return $this->mailbox();
		}
		$result = Mailbox::connect( (array) $request->get_json_params() );
		return is_wp_error( $result ) ? $result : $this->mailbox();
	}

	/**
	 * Disconnect the mailbox.
	 *
	 * @return \WP_REST_Response
	 */
	public function disconnect_mailbox() {
		Mailbox::disconnect();
		return $this->mailbox();
	}

	/**
	 * Check the mailbox now. An error is part of the answer.
	 *
	 * @return \WP_REST_Response
	 */
	public function check_mailbox() {
		Mailbox::check( true );
		return $this->mailbox();
	}

	/**
	 * Save teams.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save_teams( $request ) {
		update_option( 'cdesk_teams', Settings::sanitize_teams( $request->get_param( 'teams' ) ) );
		return rest_ensure_response( $this->team_payload() );
	}

	/**
	 * Add a team member.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function add_member( $request ) {
		$user = Team::add_member(
			(string) $request->get_param( 'email' ),
			(string) $request->get_param( 'name' ),
			'admin' === $request->get_param( 'role' ) ? 'admin' : 'agent'
		);
		if ( is_wp_error( $user ) ) {
			$user->add_data( array( 'status' => 400 ) );
			return $user;
		}
		$this->set_member_teams( $user->ID, (array) $request->get_param( 'teams' ) );
		Team::set_auto_assign( $user->ID, (bool) $request->get_param( 'auto_assign' ) );
		return rest_ensure_response( $this->team_payload() );
	}

	/**
	 * Change a member's role, teams or auto assign. Only the given fields change.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_member( $request ) {
		$user = get_userdata( (int) $request['id'] );
		if ( ! $user || ! Team::is_agent( $user->ID ) ) {
			return new \WP_Error( 'cdesk_member', __( 'Team member not found.', 'communitydesk' ), array( 'status' => 404 ) );
		}
		if ( ! Team::can_manage( $user->ID ) ) {
			return new \WP_Error( 'cdesk_forbidden', __( 'You are not allowed to change this user.', 'communitydesk' ), array( 'status' => 403 ) );
		}
		if ( null !== $request->get_param( 'role' ) ) {
			$role = 'admin' === $request->get_param( 'role' ) ? 'admin' : 'agent';
			if ( 'agent' === $role && $user->ID === get_current_user_id() ) {
				return new \WP_Error( 'cdesk_member', __( 'You cannot remove your own admin access.', 'communitydesk' ), array( 'status' => 400 ) );
			}
			Team::set_role( $user, $role );
		}
		if ( null !== $request->get_param( 'auto_assign' ) ) {
			Team::set_auto_assign( $user->ID, (bool) $request->get_param( 'auto_assign' ) );
		}
		if ( null !== $request->get_param( 'teams' ) ) {
			$this->set_member_teams( $user->ID, (array) $request->get_param( 'teams' ) );
		}
		return rest_ensure_response( $this->team_payload() );
	}

	/**
	 * Remove a member's access.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function remove_member( $request ) {
		if ( (int) $request['id'] === get_current_user_id() ) {
			return new \WP_Error( 'cdesk_member', __( 'You cannot remove yourself.', 'communitydesk' ), array( 'status' => 400 ) );
		}
		if ( ! Team::can_manage( (int) $request['id'] ) ) {
			return new \WP_Error( 'cdesk_forbidden', __( 'You are not allowed to change this user.', 'communitydesk' ), array( 'status' => 403 ) );
		}
		Team::remove_member( (int) $request['id'] );
		return rest_ensure_response( $this->team_payload() );
	}

	/**
	 * Put a user in exactly the given teams.
	 *
	 * @param int   $user_id  User id.
	 * @param array $team_ids Team ids.
	 */
	private function set_member_teams( $user_id, $team_ids ) {
		$team_ids = array_map( 'sanitize_key', $team_ids );
		$teams    = Settings::teams();
		foreach ( $teams as &$team ) {
			$members = array_diff( array_map( 'intval', $team['members'] ), array( (int) $user_id ) );
			if ( in_array( $team['id'], $team_ids, true ) ) {
				$members[] = (int) $user_id;
			}
			$team['members'] = array_values( $members );
		}
		unset( $team );
		update_option( 'cdesk_teams', $teams );
	}

	/**
	 * Agents and teams, fresh for the Team screen.
	 *
	 * @return \WP_REST_Response
	 */
	public function members() {
		return rest_ensure_response( $this->team_payload() );
	}

	/**
	 * The current member's own settings.
	 *
	 * @return \WP_REST_Response
	 */
	public function my_settings() {
		$user_id = get_current_user_id();
		return rest_ensure_response(
			array(
				'public_name' => (string) get_user_meta( $user_id, Team::META_NAME, true ),
				'signature'   => Team::signature( $user_id ),
				'profile_url' => get_edit_profile_url( $user_id ),
			)
		);
	}

	/**
	 * Save the current member's own settings.
	 *
	 * @param \WP_REST_Request $request Request with public_name or signature. Only the given fields change.
	 * @return \WP_REST_Response
	 */
	public function save_my_settings( $request ) {
		if ( null !== $request->get_param( 'public_name' ) ) {
			Team::set_public_name( get_current_user_id(), (string) $request->get_param( 'public_name' ) );
		}
		if ( null !== $request->get_param( 'signature' ) ) {
			Team::set_signature( get_current_user_id(), (string) $request->get_param( 'signature' ) );
		}
		return $this->my_settings();
	}

	/**
	 * The current member's AI agent connection.
	 *
	 * @return \WP_REST_Response
	 */
	public function my_mcp() {
		return rest_ensure_response(
			array(
				'url'        => Mcp::url(),
				'connection' => Mcp::summary( get_current_user_id() ),
			)
		);
	}

	/**
	 * Create or replace the current member's connection. The token is returned only here.
	 *
	 * @return \WP_REST_Response
	 */
	public function connect_mcp() {
		$token = Mcp::connect( get_current_user_id() );
		return rest_ensure_response(
			array(
				'url'        => Mcp::url(),
				'token'      => $token,
				'connection' => Mcp::summary( get_current_user_id() ),
			)
		);
	}

	/**
	 * Revoke the current member's connection.
	 *
	 * @return \WP_REST_Response
	 */
	public function revoke_my_mcp() {
		Mcp::revoke( get_current_user_id() );
		return $this->my_mcp();
	}

	/**
	 * Revoke a member's connection from the Team screen.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function revoke_member_mcp( $request ) {
		$user_id = (int) $request['id'];
		if ( ! Team::can_manage( $user_id ) && get_current_user_id() !== $user_id ) {
			return new \WP_Error( 'cdesk_forbidden', __( 'You are not allowed to change this user.', 'communitydesk' ), array( 'status' => 403 ) );
		}
		Mcp::revoke( $user_id );
		return rest_ensure_response( $this->team_payload() );
	}

	/**
	 * Agents and teams.
	 *
	 * @return array
	 */
	private function team_payload() {
		return array(
			'agents' => Team::agents(),
			'teams'  => Settings::teams(),
		);
	}

	/**
	 * Email templates.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_emails() {
		$templates = Emails::templates();
		foreach ( $templates as $key => &$template ) {
			$template['placeholders'] = array_keys( Emails::placeholders( $key ) );
		}
		unset( $template );
		return rest_ensure_response( array_values( $templates ) );
	}

	/**
	 * Save an email template.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_email( $request ) {
		$saved = Emails::save_template(
			$request['key'],
			array(
				'enabled' => (bool) $request->get_param( 'enabled' ),
				'subject' => (string) $request->get_param( 'subject' ),
				'body'    => (string) $request->get_param( 'body' ),
			)
		);
		if ( ! $saved ) {
			return new \WP_Error( 'cdesk_template', __( 'Unknown template.', 'communitydesk' ), array( 'status' => 404 ) );
		}
		return $this->get_emails();
	}

	/**
	 * Render a template with sample data.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function preview_email( $request ) {
		$vars = Emails::sample_vars();
		return rest_ensure_response(
			array(
				'subject' => Emails::render_subject( (string) $request->get_param( 'subject' ), $vars ),
				'html'    => Emails::layout( Emails::render_body( (string) $request->get_param( 'body' ), $vars ) ),
			)
		);
	}

	/**
	 * Send a template with sample data to the current user.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function test_email( $request ) {
		$sent = Emails::send(
			array( wp_get_current_user()->user_email ),
			array(
				'subject' => (string) $request->get_param( 'subject' ),
				'body'    => (string) $request->get_param( 'body' ),
			),
			Emails::sample_vars()
		);
		if ( ! $sent ) {
			return new \WP_Error( 'cdesk_mail', __( 'The email could not be sent. Check the mail setup of this site.', 'communitydesk' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response( array( 'sent' => true ) );
	}
}
