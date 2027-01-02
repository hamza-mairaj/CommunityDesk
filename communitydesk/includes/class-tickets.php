<?php
/**
 * Ticket storage and actions.
 *
 * Custom tables are queried directly. Every value is passed through
 * $wpdb->prepare() or $wpdb->insert()/update(). Table names come from
 * $wpdb->prefix only.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Create, read, update and delete tickets and their messages.
 */
class Tickets {

	/**
	 * Tickets table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'cdesk_tickets';
	}

	/**
	 * Messages table name.
	 *
	 * @return string
	 */
	public static function messages_table() {
		global $wpdb;
		return $wpdb->prefix . 'cdesk_messages';
	}

	/* ---------------------------------------------------------------- */
	/* Reading                                                          */
	/* ---------------------------------------------------------------- */

	/**
	 * Get a ticket row.
	 *
	 * @param int $id Ticket id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $id ) );
	}

	/**
	 * Get a ticket row by its public key.
	 *
	 * @param string $key Ticket key.
	 * @return object|null
	 */
	public static function get_by_key( $key ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE ticket_key = %s", strtoupper( sanitize_text_field( $key ) ) ) );
	}

	/**
	 * Ticket data for the browser.
	 *
	 * @param object $t Ticket row.
	 * @return array
	 */
	public static function format( $t ) {
		$agent         = $t->agent_id ? get_userdata( $t->agent_id ) : null;
		$custom_fields = json_decode( (string) $t->custom_fields, true );
		$cc            = json_decode( (string) $t->cc, true );
		$data          = array(
			'id'               => (int) $t->id,
			'key'              => $t->ticket_key,
			'subject'          => $t->subject,
			'requester'        => array(
				'name'     => $t->requester_name,
				'email'    => $t->requester_email,
				'initials' => Util::initials( $t->requester_name ? $t->requester_name : $t->requester_email ),
				'color'    => Util::color( $t->requester_email ),
			),
			'agent'            => $agent ? Team::format( $agent ) : null,
			'team_id'          => $t->team_id,
			'followers'        => array_map( 'intval', Util::unpack_list( $t->followers ) ),
			'cc'               => is_array( $cc ) ? $cc : array(),
			'status'           => $t->status,
			'folder'           => $t->folder,
			'priority'         => $t->priority,
			'source'           => $t->source,
			'language'         => $t->language,
			'rating'           => $t->rating,
			'tags'             => Util::unpack_list( $t->tags ),
			'custom_fields'    => is_array( $custom_fields ) ? $custom_fields : new \stdClass(),
			'has_attachments'  => (bool) $t->has_attachments,
			'created_at'       => Util::iso( $t->created_at ),
			'last_message_at'  => Util::iso( $t->last_message_at ),
			'last_activity_at' => Util::iso( $t->last_activity_at ),
			'portal_url'       => self::portal_url( $t ),
		);

		/**
		 * Filters ticket data sent to the admin app, the REST API and the PHP API.
		 *
		 * @param array  $data Ticket data.
		 * @param object $t    Raw ticket row.
		 */
		return apply_filters( 'communitydesk_format_ticket', $data, $t );
	}

	/**
	 * Messages of a ticket, oldest first.
	 *
	 * @param int  $ticket_id   Ticket id.
	 * @param bool $public_only Leave out private notes and events.
	 * @return array
	 */
	public static function messages( $ticket_id, $public_only = false ) {
		global $wpdb;
		$table = self::messages_table();
		$types = $public_only ? " AND type IN ('customer','agent','auto')" : '';
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE ticket_id = %d $types ORDER BY created_at ASC, id ASC", $ticket_id ) );
		return array_map( array( __CLASS__, 'format_message' ), $rows );
	}

	/**
	 * Message data for the browser.
	 *
	 * @param object $m Message row.
	 * @return array
	 */
	public static function format_message( $m ) {
		$attachments = json_decode( (string) $m->attachments, true );
		$data        = array(
			'id'           => (int) $m->id,
			'type'         => $m->type,
			'author_id'    => (int) $m->author_id,
			'author_name'  => $m->author_name,
			'author_email' => $m->author_email,
			'body'         => $m->body,
			'attachments'  => is_array( $attachments ) ? $attachments : array(),
			// Received by email. Quoted is the older conversation that was cut from the reply.
			'via_email'    => ! empty( $m->email_id ),
			'quoted'       => (string) ( $m->quoted ?? '' ),
			'ai_client'    => isset( $m->ai_client ) && '' !== $m->ai_client ? $m->ai_client : null,
			'created_at'   => Util::iso( $m->created_at ),
		);

		/**
		 * Filters message data sent to the admin app, the REST API and the PHP API.
		 *
		 * @param array  $data Message data.
		 * @param object $m    Raw message row.
		 */
		return apply_filters( 'communitydesk_format_message', $data, $m );
	}

	/**
	 * Public URL where the requester views and replies to the ticket.
	 *
	 * @param object $ticket Ticket row.
	 * @return string
	 */
	public static function portal_url( $ticket ) {
		$page = (int) Settings::get()['portal_page'];
		$base = $page ? get_permalink( $page ) : home_url( '/' );
		$url  = add_query_arg(
			array(
				'cdesk_ticket' => $ticket->ticket_key,
				'cdesk_token'  => $ticket->access_token,
			),
			$base
		);

		/**
		 * Filters the private customer link of a ticket.
		 *
		 * @param string $url    Link.
		 * @param object $ticket Ticket row.
		 */
		return apply_filters( 'communitydesk_portal_url', $url, $ticket );
	}

	/**
	 * Admin URL of a ticket.
	 *
	 * @param object $ticket Ticket row.
	 * @return string
	 */
	public static function admin_url( $ticket ) {
		return admin_url( 'admin.php?page=communitydesk#/ticket/' . (int) $ticket->id );
	}

	/**
	 * Does the token belong to the ticket.
	 *
	 * @param object $ticket Ticket row.
	 * @param string $token  Token.
	 * @return bool
	 */
	public static function check_token( $ticket, $token ) {
		return $ticket && '' !== $ticket->access_token && hash_equals( $ticket->access_token, (string) $token );
	}

	/* ---------------------------------------------------------------- */
	/* Writing                                                          */
	/* ---------------------------------------------------------------- */

	/**
	 * Create a ticket with its first message.
	 *
	 * @param array $data subject, name, email, message (HTML), attachments, priority, status, source,
	 *                    custom_fields, agent_id, team_id, tags, as_agent.
	 * @return object|\WP_Error Ticket row.
	 */
	public static function create( $data ) {
		global $wpdb;

		/**
		 * Filters the data used to create a ticket.
		 *
		 * @param array $data Ticket data.
		 */
		$data     = apply_filters( 'communitydesk_ticket_data', (array) $data );
		$settings = Settings::get();
		$email    = sanitize_email( $data['email'] ?? '' );
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'communitydesk_email', __( 'Please enter a valid email address.', 'communitydesk' ), array( 'status' => 400 ) );
		}
		$subject = sanitize_text_field( $data['subject'] ?? '' );
		if ( '' === $subject ) {
			return new \WP_Error( 'cdesk_subject', __( 'Please enter a subject.', 'communitydesk' ), array( 'status' => 400 ) );
		}

		/**
		 * Short circuits ticket creation. Return a WP_Error to stop the ticket, for example
		 * for a spam check. Return null to continue.
		 *
		 * @param null|\WP_Error $pre  Null to continue.
		 * @param array          $data Ticket data.
		 */
		$pre = apply_filters( 'communitydesk_pre_create_ticket', null, $data );
		if ( is_wp_error( $pre ) ) {
			return $pre;
		}

		$name     = sanitize_text_field( $data['name'] ?? '' );
		$priority = $data['priority'] ?? '';
		$role     = '';
		if ( ! $priority ) {
			list( $priority, $role ) = self::requester_priority( $email, $data );
		}
		$status   = $data['status'] ?? 'open';
		$source   = $data['source'] ?? 'portal';
		$agent_id = absint( $data['agent_id'] ?? 0 );
		$auto     = false;
		if ( ! $agent_id && in_array( $source, array( 'portal', 'email' ), true ) ) {
			/**
			 * Filters the agent a new ticket from a customer is automatically assigned to.
			 * The default takes turns between members with auto assign on. Return 0 to leave it unassigned.
			 *
			 * @param int   $agent_id User id or 0.
			 * @param array $data     Ticket data.
			 */
			$agent_id = absint( apply_filters( 'communitydesk_auto_assign_agent', Team::next_auto_assignee(), $data ) );
			$auto     = (bool) $agent_id;
		}
		$now      = Util::now();

		$row = array(
				'ticket_key'       => self::generate_key(),
				'subject'          => $subject,
				'requester_name'   => $name,
				'requester_email'  => $email,
				'cc'               => '',
				'agent_id'         => ( $agent_id && Team::is_agent( $agent_id ) ) ? $agent_id : 0,
				'team_id'          => sanitize_key( $data['team_id'] ?? $settings['default_team'] ),
				'followers'        => '',
				'status'           => isset( Settings::statuses()[ $status ] ) ? $status : 'open',
				'folder'           => 'inbox',
				'priority'         => isset( Settings::priorities()[ $priority ] ) ? $priority : 'medium',
				'source'           => isset( Settings::sources()[ $source ] ) ? $source : 'portal',
				'language'         => sanitize_text_field( $data['language'] ?? self::site_language() ),
				'tags'             => Util::pack_list( array_map( 'sanitize_text_field', (array) ( $data['tags'] ?? array() ) ) ),
				'custom_fields'    => wp_json_encode( self::clean_custom_fields( $data['custom_fields'] ?? array() ) ),
				'has_attachments'  => 0,
				'access_token'     => wp_generate_password( 40, false ),
				'created_at'       => $now,
				'last_message_at'  => $now,
				'last_activity_at' => $now,
		);

		/**
		 * Filters the database row of a new ticket right before it is inserted.
		 *
		 * @param array $row  Column values.
		 * @param array $data Ticket data.
		 */
		$row = apply_filters( 'communitydesk_insert_ticket_row', $row, $data );
		$wpdb->insert( self::table(), $row );
		$id = (int) $wpdb->insert_id;
		if ( ! $id ) {
			return new \WP_Error( 'cdesk_db', __( 'The ticket could not be saved.', 'communitydesk' ), array( 'status' => 500 ) );
		}

		$message = Util::clean_html( $data['message'] ?? '' );
		$as_agent = ! empty( $data['as_agent'] ) && Team::is_agent();
		if ( $as_agent ) {
			$user = wp_get_current_user();
			self::insert_message( $id, 'agent', $message, self::author_args( $user, $data['attachments'] ?? array() ) );
		} else {
			self::insert_message(
				$id,
				'customer',
				$message,
				array(
					'author_name'  => $name,
					'author_email' => $email,
					'attachments'  => $data['attachments'] ?? array(),
					'email_id'     => $data['email_id'] ?? '',
				)
			);
		}

		if ( $role ) {
			/* translators: 1: priority, 2: user role */
			self::log_event( $id, sprintf( __( 'Priority was set to %1$s because of the role %2$s', 'communitydesk' ), '<b>' . esc_html( Settings::priorities()[ $priority ] ) . '</b>', '<b>' . esc_html( $role ) . '</b>' ), false );
		}
		if ( $auto ) {
			/* translators: %s: agent name */
			self::log_event( $id, sprintf( __( 'Ticket was automatically assigned to %s', 'communitydesk' ), '<b>' . esc_html( get_userdata( $agent_id )->display_name ) . '</b>' ), false );
		}

		$ticket = self::get( $id );
		if ( $as_agent ) {
			Emails::to_customer( $ticket, 'agent_reply', array( 'message' => $message ) );
		} else {
			Emails::to_customer( $ticket, 'new_ticket_customer', array( 'message' => $message ) );
			Emails::new_ticket_to_agents( $ticket, $message );
		}
		if ( $ticket->agent_id && (int) $ticket->agent_id !== get_current_user_id() ) {
			Emails::to_agent( $ticket, (int) $ticket->agent_id, 'ticket_assigned' );
		}

		/**
		 * Fires after a ticket and its first message are created and emails are sent.
		 *
		 * @param object $ticket Ticket row.
		 * @param array  $data   Ticket data.
		 */
		do_action( 'communitydesk_ticket_created', $ticket, $data );
		return $ticket;
	}

	/**
	 * Priority of a new ticket from the user roles of the requester. With several roles
	 * the highest priority wins. The history says why, since the email address is not verified.
	 *
	 * @param string $email Requester email.
	 * @param array  $data  Ticket data.
	 * @return array Priority key, and the name of the role that set it or an empty string.
	 */
	private static function requester_priority( $email, $data ) {
		$rules    = Settings::get()['role_priorities'];
		$ranks    = array_flip( array_keys( Settings::priorities() ) );
		$user     = $rules ? get_user_by( 'email', $email ) : null;
		$priority = '';
		$role     = '';
		foreach ( $user ? $user->roles : array() as $slug ) {
			$rule = $rules[ $slug ] ?? '';
			if ( isset( $ranks[ $rule ] ) && ( '' === $priority || $ranks[ $rule ] > $ranks[ $priority ] ) ) {
				$priority = $rule;
				$role     = $slug;
			}
		}

		/**
		 * Filters the priority of a new ticket that was created without one.
		 *
		 * @param string $priority Priority from the user role rules, or an empty string for medium.
		 * @param string $email    Requester email. Visitors type it themselves, it is not verified.
		 * @param array  $data     Ticket data.
		 */
		$filtered = apply_filters( 'communitydesk_requester_priority', $priority, $email, $data );
		if ( ! $role || $filtered !== $priority ) {
			return array( $filtered ? $filtered : 'medium', '' );
		}
		return array( $priority, Settings::roles()[ $role ] ?? $role );
	}

	/**
	 * Add a reply.
	 *
	 * @param object $ticket      Ticket row.
	 * @param string $type        customer, agent or note.
	 * @param string $body        HTML body.
	 * @param array  $attachments Attachments.
	 * @param string $status      Status to set after an agent reply or note.
	 * @param array  $email       For a reply by email: author_name, author_email, email_id and quoted.
	 * @return int|\WP_Error Message id.
	 */
	public static function reply( $ticket, $type, $body, $attachments = array(), $status = '', $email = array() ) {
		/**
		 * Filters the body of a reply or note before it is saved.
		 *
		 * @param string $body   HTML body.
		 * @param string $type   customer, agent or note.
		 * @param object $ticket Ticket row.
		 */
		// Each agent's own signature closes their replies to customers.
		if ( 'agent' === $type && get_current_user_id() ) {
			$signature = Team::signature( get_current_user_id() );
			if ( '' !== $signature ) {
				$body .= '<p>--</p>' . $signature;
			}
		}
		$body = Util::clean_html( apply_filters( 'communitydesk_reply_body', $body, $type, $ticket ) );

		/**
		 * Short circuits a reply. Return a WP_Error to stop it.
		 *
		 * @param null|\WP_Error $pre    Null to continue.
		 * @param object         $ticket Ticket row.
		 * @param string         $type   customer, agent or note.
		 * @param string         $body   HTML body.
		 */
		$pre = apply_filters( 'communitydesk_pre_add_reply', null, $ticket, $type, $body );
		if ( is_wp_error( $pre ) ) {
			return $pre;
		}
		if ( '' === trim( wp_strip_all_tags( $body ) ) && ! $attachments && false === strpos( $body, '<img' ) ) {
			return new \WP_Error( 'cdesk_empty', __( 'The message is empty.', 'communitydesk' ), array( 'status' => 400 ) );
		}

		if ( 'customer' === $type || 'held' === $type ) {
			$id = self::insert_message(
				$ticket->id,
				$type,
				$body,
				$email + array(
					'author_name'  => $ticket->requester_name,
					'author_email' => $ticket->requester_email,
					'attachments'  => $attachments,
				)
			);
			if ( ! $id ) {
				return new \WP_Error( 'cdesk_db', __( 'The message could not be saved.', 'communitydesk' ), array( 'status' => 500 ) );
			}
			self::reopen( $ticket );
			if ( 'held' === $type ) {
				/* translators: %s: email address */
				$notice = sprintf( __( 'An email from %s waits for approval. Open the ticket to read it.', 'communitydesk' ), $email['author_email'] );
				self::log_event( $ticket->id, esc_html( $notice ), false );
				Emails::customer_reply_to_agents( self::get( $ticket->id ), '<p>' . esc_html( $notice ) . '</p>' );
				return $id;
			}
			Emails::customer_reply_to_agents( self::get( $ticket->id ), $body );
			self::reply_added( $id, $ticket, 'customer' );
			return $id;
		}

		$type = 'note' === $type ? 'note' : 'agent';
		$id   = self::insert_message( $ticket->id, $type, $body, self::author_args( wp_get_current_user(), $attachments ) );
		if ( 'agent' === $type ) {
			Emails::to_customer(
				$ticket,
				'agent_reply',
				array(
					'message'     => $body,
					'attachments' => $attachments,
				)
			);
		} else {
			Emails::note_to_followers( $ticket, $body );
		}
		if ( $status ) {
			self::update( $ticket->id, array( 'status' => $status ) );
		}
		self::reply_added( $id, $ticket, $type );
		return $id;
	}

	/**
	 * Bring a ticket back to the team after a customer wrote.
	 *
	 * @param object $ticket Ticket row.
	 */
	private static function reopen( $ticket ) {
		$changes = array( 'status' => 'open' );
		if ( in_array( $ticket->folder, array( 'archive', 'trash' ), true ) ) {
			$changes['folder'] = 'inbox';
		}
		self::update( $ticket->id, $changes, false );
	}

	/**
	 * A message row that waits for approval.
	 *
	 * @param int $message_id Message id.
	 * @return object|null
	 */
	private static function held( $message_id ) {
		global $wpdb;
		$table = self::messages_table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d AND type = 'held'", $message_id ) );
	}

	/**
	 * Accept an email that waits for approval. It becomes a customer reply.
	 *
	 * @param int $message_id Message id.
	 * @return object|\WP_Error Ticket row.
	 */
	public static function approve_email( $message_id ) {
		global $wpdb;
		$message = self::held( $message_id );
		$ticket  = $message ? self::get( $message->ticket_id ) : null;
		if ( ! $ticket || ! $wpdb->update( self::messages_table(), array( 'type' => 'customer' ), array( 'id' => $message->id, 'type' => 'held' ) ) ) {
			return new \WP_Error( 'cdesk_missing', __( 'This email no longer waits for approval.', 'communitydesk' ), array( 'status' => 404 ) );
		}
		$wpdb->update( self::table(), array( 'last_message_at' => $message->created_at ), array( 'id' => $ticket->id ) );
		self::reopen( $ticket );
		/* translators: %s: email address */
		self::log_event( $ticket->id, sprintf( __( 'approved the email from %s', 'communitydesk' ), '<b>' . esc_html( $message->author_email ) . '</b>' ) );
		self::reply_added( (int) $message->id, $ticket, 'customer' );
		return self::get( $ticket->id );
	}

	/**
	 * Delete an email that waits for approval, with its files.
	 *
	 * @param int $message_id Message id.
	 * @return object|\WP_Error Ticket row.
	 */
	public static function discard_email( $message_id ) {
		global $wpdb;
		$message = self::held( $message_id );
		if ( ! $message || ! $wpdb->delete( self::messages_table(), array( 'id' => $message->id, 'type' => 'held' ) ) ) {
			return new \WP_Error( 'cdesk_missing', __( 'This email no longer waits for approval.', 'communitydesk' ), array( 'status' => 404 ) );
		}
		foreach ( (array) json_decode( (string) $message->attachments, true ) as $file ) {
			Uploads::delete_file( $file['url'] ?? '' );
		}
		/* translators: %s: email address */
		self::log_event( $message->ticket_id, sprintf( __( 'deleted the email from %s that waited for approval', 'communitydesk' ), '<b>' . esc_html( $message->author_email ) . '</b>' ) );
		return self::get( $message->ticket_id );
	}

	/**
	 * Was this email added before.
	 *
	 * @param string $email_id Hashed message id.
	 * @return bool
	 */
	public static function has_email( $email_id ) {
		global $wpdb;
		$table = self::messages_table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE email_id = %s LIMIT 1", $email_id ) );
	}

	/**
	 * Does this person have a ticket in the Spam folder.
	 *
	 * @param string $email Email address.
	 * @return bool
	 */
	public static function in_spam( $email ) {
		global $wpdb;
		$table = self::table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE requester_email = %s AND folder = 'spam' LIMIT 1", $email ) );
	}

	/**
	 * Fire the reply action.
	 *
	 * @param int    $message_id Message id.
	 * @param object $ticket     Ticket row before the reply.
	 * @param string $type       customer, agent or note.
	 */
	private static function reply_added( $message_id, $ticket, $type ) {
		/**
		 * Fires after a customer reply, agent reply or private note is added and emails are sent.
		 *
		 * @param int    $message_id Message id.
		 * @param object $ticket     Ticket row, read again after the reply.
		 * @param string $type       customer, agent or note.
		 */
		do_action( 'communitydesk_reply_added', $message_id, self::get( $ticket->id ), $type );
	}

	/**
	 * Update ticket fields, log what changed and send related emails.
	 *
	 * @param int   $id      Ticket id.
	 * @param array $changes Changes.
	 * @param bool  $log     Write events to the ticket history.
	 * @param bool  $notify  Send emails triggered by the change.
	 * @return object|\WP_Error Updated ticket row.
	 */
	public static function update( $id, $changes, $log = true, $notify = true ) {
		global $wpdb;
		$ticket = self::get( $id );
		if ( ! $ticket ) {
			return new \WP_Error( 'cdesk_missing', __( 'Ticket not found.', 'communitydesk' ), array( 'status' => 404 ) );
		}

		/**
		 * Filters the requested changes before a ticket is updated.
		 *
		 * @param array  $changes Changes keyed by field.
		 * @param object $ticket  Ticket row before the update.
		 */
		$changes = (array) apply_filters( 'communitydesk_ticket_changes', $changes, $ticket );
		$data    = array();
		$events  = array();

		if ( isset( $changes['subject'] ) ) {
			$subject = sanitize_text_field( $changes['subject'] );
			if ( '' !== $subject && $subject !== $ticket->subject ) {
				$data['subject'] = $subject;
				/* translators: %s: new subject */
				$events[] = sprintf( __( 'renamed the ticket to %s', 'communitydesk' ), '<b>' . esc_html( $subject ) . '</b>' );
			}
		}
		$statuses = Settings::statuses();
		if ( isset( $changes['status'] ) && isset( $statuses[ $changes['status'] ] ) && $changes['status'] !== $ticket->status ) {
			$data['status'] = $changes['status'];
			/* translators: %s: status */
			$events[] = sprintf( __( 'changed status to %s', 'communitydesk' ), '<b>' . esc_html( $statuses[ $changes['status'] ] ) . '</b>' );
		}
		$priorities = Settings::priorities();
		if ( isset( $changes['priority'] ) && isset( $priorities[ $changes['priority'] ] ) && $changes['priority'] !== $ticket->priority ) {
			$data['priority'] = $changes['priority'];
			/* translators: %s: priority */
			$events[] = sprintf( __( 'changed priority to %s', 'communitydesk' ), '<b>' . esc_html( $priorities[ $changes['priority'] ] ) . '</b>' );
		}
		$folders = Settings::folders();
		if ( isset( $changes['folder'] ) && isset( $folders[ $changes['folder'] ] ) && $changes['folder'] !== $ticket->folder ) {
			$data['folder'] = $changes['folder'];
			/* translators: %s: folder name */
			$events[] = sprintf( __( 'moved the ticket to %s', 'communitydesk' ), '<b>' . esc_html( $folders[ $changes['folder'] ] ) . '</b>' );
		}
		if ( isset( $changes['agent_id'] ) && (int) $changes['agent_id'] !== (int) $ticket->agent_id ) {
			$agent_id = (int) $changes['agent_id'];
			if ( $agent_id && ! Team::is_agent( $agent_id ) ) {
				return new \WP_Error( 'cdesk_agent', __( 'That user is not a team member.', 'communitydesk' ), array( 'status' => 400 ) );
			}
			$data['agent_id'] = $agent_id;
			/* translators: %s: agent name */
			$events[] = $agent_id ? sprintf( __( 'assigned the ticket to %s', 'communitydesk' ), '<b>' . esc_html( get_userdata( $agent_id )->display_name ) . '</b>' ) : __( 'unassigned the ticket', 'communitydesk' );
		}
		if ( isset( $changes['team_id'] ) && $changes['team_id'] !== $ticket->team_id ) {
			$team            = Settings::team( $changes['team_id'] );
			$data['team_id'] = $team ? $team['id'] : '';
			/* translators: %s: team name */
			$events[] = $team ? sprintf( __( 'moved the ticket to team %s', 'communitydesk' ), '<b>' . esc_html( $team['name'] ) . '</b>' ) : __( 'removed the team', 'communitydesk' );
		}
		if ( isset( $changes['tags'] ) ) {
			$data['tags'] = Util::pack_list( array_map( 'sanitize_text_field', (array) $changes['tags'] ) );
		}
		if ( isset( $changes['followers'] ) ) {
			$data['followers'] = Util::pack_list( array_filter( array_map( 'absint', (array) $changes['followers'] ), array( Team::class, 'is_agent' ) ) );
		}
		if ( isset( $changes['cc'] ) ) {
			$data['cc'] = wp_json_encode( array_values( array_unique( array_filter( array_map( 'sanitize_email', (array) $changes['cc'] ), 'is_email' ) ) ) );
		}
		if ( isset( $changes['custom_fields'] ) ) {
			$data['custom_fields'] = wp_json_encode( self::clean_custom_fields( (array) $changes['custom_fields'] ) );
		}
		if ( isset( $changes['language'] ) ) {
			$data['language'] = sanitize_text_field( $changes['language'] );
		}
		if ( isset( $changes['rating'] ) && in_array( $changes['rating'], array( '', 'good', 'bad' ), true ) && $changes['rating'] !== $ticket->rating ) {
			$data['rating'] = $changes['rating'];
		}
		if ( isset( $changes['requester_name'] ) ) {
			$data['requester_name'] = sanitize_text_field( $changes['requester_name'] );
		}
		if ( isset( $changes['requester_email'] ) ) {
			$email = sanitize_email( $changes['requester_email'] );
			if ( ! is_email( $email ) ) {
				return new \WP_Error( 'communitydesk_email', __( 'Please enter a valid email address.', 'communitydesk' ), array( 'status' => 400 ) );
			}
			if ( $email !== $ticket->requester_email ) {
				$data['requester_email'] = $email;
				// The old requester has the private link, so it must stop working.
				$data['access_token'] = wp_generate_password( 40, false );
				/* translators: %s: email address */
				$events[] = sprintf( __( 'changed the requester to %s', 'communitydesk' ), '<b>' . esc_html( $email ) . '</b>' );
			}
		}

		if ( ! $data ) {
			return $ticket;
		}
		$data['last_activity_at'] = Util::now();
		$wpdb->update( self::table(), $data, array( 'id' => $id ) );

		if ( $log ) {
			foreach ( $events as $event ) {
				self::log_event( $id, $event );
			}
		}

		$updated = self::get( $id );
		self::fire_update_actions( $updated, $ticket, $data );
		if ( ! $notify ) {
			return $updated;
		}
		if ( ! empty( $data['agent_id'] ) && (int) $data['agent_id'] !== get_current_user_id() ) {
			Emails::to_agent( $updated, (int) $data['agent_id'], 'ticket_assigned' );
		}
		if ( isset( $data['status'] ) && 'solved' === $data['status'] ) {
			Emails::to_customer( $updated, 'ticket_solved' );
		}
		return $updated;
	}

	/**
	 * Fire the actions that describe an update.
	 *
	 * @param object $updated Ticket row after the update.
	 * @param object $old     Ticket row before the update.
	 * @param array  $data    Changed columns.
	 */
	private static function fire_update_actions( $updated, $old, $data ) {
		/**
		 * Fires after a ticket is updated.
		 *
		 * @param object $updated Ticket row after the update.
		 * @param object $old     Ticket row before the update.
		 * @param array  $data    Changed columns and their new values.
		 */
		do_action( 'communitydesk_ticket_updated', $updated, $old, $data );

		if ( isset( $data['status'] ) ) {
			/**
			 * Fires when the status of a ticket changes.
			 *
			 * @param object $updated    Ticket row.
			 * @param string $new_status New status.
			 * @param string $old_status Old status.
			 */
			do_action( 'communitydesk_ticket_status_changed', $updated, $data['status'], $old->status );
		}
		if ( isset( $data['agent_id'] ) ) {
			/**
			 * Fires when a ticket is assigned, reassigned or unassigned.
			 *
			 * @param object $updated      Ticket row.
			 * @param int    $new_agent_id New agent user id, 0 when unassigned.
			 * @param int    $old_agent_id Old agent user id.
			 */
			do_action( 'communitydesk_ticket_assigned', $updated, (int) $data['agent_id'], (int) $old->agent_id );
		}
		if ( isset( $data['folder'] ) ) {
			/**
			 * Fires when a ticket moves between inbox, archive, spam and trash.
			 *
			 * @param object $updated    Ticket row.
			 * @param string $new_folder New folder.
			 * @param string $old_folder Old folder.
			 */
			do_action( 'communitydesk_ticket_moved', $updated, $data['folder'], $old->folder );
		}
		if ( isset( $data['rating'] ) ) {
			/**
			 * Fires when the requester rates a ticket.
			 *
			 * @param object $updated Ticket row.
			 * @param string $rating  good, bad or an empty string.
			 */
			do_action( 'communitydesk_ticket_rated', $updated, $data['rating'] );
		}
	}

	/**
	 * Delete a ticket and its messages for good.
	 *
	 * @param int $id Ticket id.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		$ticket = self::get( $id );
		if ( ! $ticket ) {
			return false;
		}

		/**
		 * Fires right before a ticket and its messages are deleted for good.
		 *
		 * @param object $ticket Ticket row.
		 */
		do_action( 'communitydesk_before_delete_ticket', $ticket );

		// Customer files go with the ticket.
		$attachments = $wpdb->get_col( $wpdb->prepare( 'SELECT attachments FROM ' . self::messages_table() . " WHERE ticket_id = %d AND attachments <> ''", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		foreach ( $attachments as $json ) {
			foreach ( (array) json_decode( $json, true ) as $file ) {
				Uploads::delete_file( $file['url'] ?? '' );
			}
		}
		$wpdb->delete( self::messages_table(), array( 'ticket_id' => $id ) );
		$deleted = (bool) $wpdb->delete( self::table(), array( 'id' => $id ) );

		/**
		 * Fires after a ticket is deleted for good.
		 *
		 * @param int    $id     Ticket id.
		 * @param object $ticket Ticket row as it was.
		 */
		do_action( 'communitydesk_ticket_deleted', (int) $id, $ticket );
		return $deleted;
	}

	/**
	 * Move every message of one ticket into another and trash the first.
	 *
	 * @param int $source_id Ticket merged away.
	 * @param int $target_id Ticket kept.
	 * @return object|\WP_Error Target ticket row.
	 */
	public static function merge( $source_id, $target_id ) {
		global $wpdb;
		$source = self::get( $source_id );
		$target = self::get( $target_id );
		if ( ! $source || ! $target || (int) $source_id === (int) $target_id ) {
			return new \WP_Error( 'cdesk_merge', __( 'Those tickets cannot be merged.', 'communitydesk' ), array( 'status' => 400 ) );
		}
		$wpdb->update( self::messages_table(), array( 'ticket_id' => $target_id ), array( 'ticket_id' => $source_id ) );
		$wpdb->update(
			self::table(),
			array(
				'tags'            => Util::pack_list( array_merge( Util::unpack_list( $target->tags ), Util::unpack_list( $source->tags ) ) ),
				'has_attachments' => ( $target->has_attachments || $source->has_attachments ) ? 1 : 0,
				'last_message_at' => max( $target->last_message_at, $source->last_message_at ),
			),
			array( 'id' => $target_id )
		);
		/* translators: 1: ticket key, 2: ticket subject */
		self::log_event( $target_id, sprintf( __( 'merged ticket %1$s (%2$s) into this ticket', 'communitydesk' ), '<b>' . esc_html( $source->ticket_key ) . '</b>', esc_html( $source->subject ) ) );
		/* translators: %s: ticket key */
		self::log_event( $source_id, sprintf( __( 'merged this ticket into %s', 'communitydesk' ), '<b>' . esc_html( $target->ticket_key ) . '</b>' ) );
		self::update( $source_id, array( 'folder' => 'trash' ), false );
		$target = self::get( $target_id );

		/**
		 * Fires after one ticket is merged into another.
		 *
		 * @param object $target Ticket that was kept.
		 * @param object $source Ticket that was merged and moved to the trash.
		 */
		do_action( 'communitydesk_tickets_merged', $target, $source );
		return $target;
	}

	/**
	 * Store a line in the ticket history.
	 *
	 * @param int    $ticket_id   Ticket id.
	 * @param string $html        Event text, already escaped.
	 * @param bool   $with_author Credit the current user.
	 * @return int
	 */
	public static function log_event( $ticket_id, $html, $with_author = true ) {
		$user = $with_author ? wp_get_current_user() : new \WP_User();
		return self::insert_message(
			$ticket_id,
			'event',
			$html,
			array(
				'author_id'   => $user->ID,
				'author_name' => $user->ID ? $user->display_name : '',
			)
		);
	}

	/**
	 * Store an automated message sent to the requester.
	 *
	 * @param int    $ticket_id Ticket id.
	 * @param string $html      Body.
	 * @return int
	 */
	public static function log_auto_message( $ticket_id, $html ) {
		return self::insert_message( $ticket_id, 'auto', $html );
	}

	/**
	 * Insert a message row and update ticket timestamps.
	 *
	 * @param int    $ticket_id Ticket id.
	 * @param string $type      customer, agent, note, auto, event or held, an email that waits for approval.
	 * @param string $body      Body.
	 * @param array  $args      Author and attachments.
	 * @return int
	 */
	private static function insert_message( $ticket_id, $type, $body, $args = array() ) {
		global $wpdb;
		$now  = Util::now();
		$args = wp_parse_args(
			$args,
			array(
				'author_id'    => 0,
				'author_name'  => '',
				'author_email' => '',
				'attachments'  => array(),
				'email_id'     => '',
				'quoted'       => '',
			)
		);
		$saved = $wpdb->insert(
			self::messages_table(),
			array(
				'ticket_id'    => (int) $ticket_id,
				'type'         => $type,
				'author_id'    => (int) $args['author_id'],
				'author_name'  => sanitize_text_field( $args['author_name'] ),
				'author_email' => sanitize_email( $args['author_email'] ),
				'body'         => Util::clean_html( $body ),
				'attachments'  => $args['attachments'] ? wp_json_encode( $args['attachments'] ) : '',
				// Written by a member's AI agent over MCP. Automatic entries stay unlabeled.
				'ai_client'    => $args['author_id'] && (int) $args['author_id'] === get_current_user_id() ? Mcp::current_client() : '',
				'email_id'     => $args['email_id'],
				'quoted'       => sanitize_textarea_field( $args['quoted'] ),
				'created_at'   => $now,
			)
		);
		if ( ! $saved ) {
			return 0;
		}
		$update = array( 'last_activity_at' => $now );
		if ( in_array( $type, array( 'customer', 'agent' ), true ) ) {
			$update['last_message_at'] = $now;
		}
		if ( $args['attachments'] ) {
			$update['has_attachments'] = 1;
		}
		$message_id = (int) $wpdb->insert_id;
		$wpdb->update( self::table(), $update, array( 'id' => (int) $ticket_id ) );

		/**
		 * Fires after any message row is stored, including history events and automated messages.
		 *
		 * @param int    $message_id Message id.
		 * @param int    $ticket_id  Ticket id.
		 * @param string $type       customer, agent, note, auto or event.
		 */
		do_action( 'communitydesk_message_inserted', $message_id, (int) $ticket_id, $type );
		return $message_id;
	}

	/**
	 * Author fields for a team member.
	 *
	 * @param \WP_User $user        User.
	 * @param array    $attachments Attachments.
	 * @return array
	 */
	private static function author_args( $user, $attachments ) {
		return array(
			'author_id'    => $user->ID,
			'author_name'  => $user->display_name,
			'author_email' => $user->user_email,
			'attachments'  => $attachments,
		);
	}

	/**
	 * Keep only values of defined custom fields.
	 *
	 * @param array $values Raw values.
	 * @return array
	 */
	public static function clean_custom_fields( $values ) {
		$values = (array) $values;
		$out    = array();

		/**
		 * Filters extra fields an add-on stores on tickets, next to the custom fields admins
		 * create. They are not listed on the Custom fields screen or the support form.
		 * Each field needs a key and a type: text, textarea, url or select with options.
		 *
		 * @param array $fields Field definitions.
		 */
		$extra = (array) apply_filters( 'communitydesk_extra_fields', array() );
		foreach ( array_merge( Settings::custom_fields(), $extra ) as $def ) {
			$def = wp_parse_args(
				(array) $def,
				array(
					'key'     => '',
					'type'    => 'text',
					'options' => array(),
				)
			);
			if ( ! isset( $values[ $def['key'] ] ) ) {
				continue;
			}
			$value = (string) $values[ $def['key'] ];
			if ( 'textarea' === $def['type'] ) {
				$value = sanitize_textarea_field( $value );
			} elseif ( 'url' === $def['type'] ) {
				$value = esc_url_raw( $value );
			} else {
				$value = sanitize_text_field( $value );
			}
			if ( 'select' === $def['type'] && '' !== $value && ! in_array( $value, $def['options'], true ) ) {
				continue;
			}
			$out[ $def['key'] ] = $value;
		}
		return $out;
	}

	/**
	 * A unique six character key.
	 *
	 * @return string
	 */
	private static function generate_key() {
		global $wpdb;
		$table = self::table();
		$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		do {
			$key = '';
			for ( $i = 0; $i < 6; $i++ ) {
				$key .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
			}
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE ticket_key = %s", $key ) );
		} while ( $exists );
		return $key;
	}

	/**
	 * Site language name, used as the default ticket language.
	 *
	 * @return string
	 */
	private static function site_language() {
		$locale = get_locale();
		if ( function_exists( 'locale_get_display_language' ) ) {
			return locale_get_display_language( $locale, 'en' );
		}
		return $locale;
	}
}
