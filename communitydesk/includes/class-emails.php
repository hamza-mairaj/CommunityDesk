<?php
/**
 * Email templates and sending.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Editable email templates with placeholders.
 */
class Emails {

	/**
	 * Template definitions with default copy.
	 *
	 * @return array
	 */
	public static function definitions() {
		$definitions = array(
			'new_ticket_customer'  => array(
				'label'       => __( 'New ticket confirmation', 'communitydesk' ),
				'description' => __( 'Sent to the requester when a ticket is created.', 'communitydesk' ),
				'recipient'   => 'customer',
				'subject'     => __( '[{ticket_id}] {ticket_subject}', 'communitydesk' ),
				'body'        => __( '<p>Hi {requester_name},</p><p>Your support request has been received, and a ticket has been created with the following ID: <strong>{ticket_id}</strong>.</p><p>Our team is reviewing your message and will get back to you shortly. Please allow 1 to 3 business days for a response, although we often reply sooner.</p><p>If you have more details to share, you can add them to your ticket here: <a href="{ticket_url}">View your ticket</a></p><p>Thank you for choosing {brand_name}.</p>', 'communitydesk' ),
			),
			'agent_reply'          => array(
				'label'       => __( 'Agent reply', 'communitydesk' ),
				'description' => __( 'Sent to the requester and CC people when an agent replies.', 'communitydesk' ),
				'recipient'   => 'customer',
				'subject'     => __( 'Re: [{ticket_id}] {ticket_subject}', 'communitydesk' ),
				'body'        => Mailbox::connected()
					? __( '{message}<p style="margin-top:24px;color:#6b7280;font-size:13px">Reply to this email or open your ticket here: <a href="{ticket_url}">View ticket {ticket_id}</a></p>', 'communitydesk' )
					: __( '{message}<p style="margin-top:24px;color:#6b7280;font-size:13px">To reply, open your ticket here: <a href="{ticket_url}">View ticket {ticket_id}</a></p>', 'communitydesk' ),
			),
			'ticket_solved'        => array(
				'label'       => __( 'Ticket solved', 'communitydesk' ),
				'description' => __( 'Sent to the requester when the ticket status changes to Solved. Includes a rating request.', 'communitydesk' ),
				'recipient'   => 'customer',
				'subject'     => __( '[{ticket_id}] Your ticket has been solved', 'communitydesk' ),
				'body'        => __( '<p>Hi {requester_name},</p><p>We marked your ticket <strong>{ticket_subject}</strong> as solved. If something is still not right, simply reply on your ticket page and we will reopen it.</p><p>How would you rate the support you received?</p><p><a href="{rating_good_url}">Good, I am satisfied</a> &nbsp; or &nbsp; <a href="{rating_bad_url}">Bad, I am unsatisfied</a></p><p>Thank you,<br>{brand_name}</p>', 'communitydesk' ),
			),
			'ticket_links'         => array(
				'label'       => __( 'Ticket links', 'communitydesk' ),
				'description' => __( 'Sent when someone asks for their ticket links on the support page.', 'communitydesk' ),
				'recipient'   => 'customer',
				'subject'     => __( 'Your support tickets at {brand_name}', 'communitydesk' ),
				'body'        => __( '<p>Hi,</p><p>Here are the support tickets linked to this email address. Click a ticket to read the conversation and reply.</p>{ticket_list}<p>If you did not ask for this email, you can ignore it.</p><p>{brand_name}</p>', 'communitydesk' ),
			),
			'new_ticket_agents'    => array(
				'label'       => __( 'New ticket notification', 'communitydesk' ),
				'description' => __( 'Sent to team members when a customer opens a new ticket.', 'communitydesk' ),
				'recipient'   => 'agent',
				'subject'     => __( 'New ticket [{ticket_id}] {ticket_subject}', 'communitydesk' ),
				'body'        => __( '<p><strong>{requester_name}</strong> ({requester_email}) opened a new ticket.</p>{message}<p><a href="{admin_ticket_url}">Open the ticket</a></p>', 'communitydesk' ),
			),
			'customer_reply_agent' => array(
				'label'       => __( 'Customer reply notification', 'communitydesk' ),
				'description' => __( 'Sent to the assigned agent and followers when the requester replies. Goes to the whole team when nobody is assigned.', 'communitydesk' ),
				'recipient'   => 'agent',
				'subject'     => __( 'New reply on [{ticket_id}] {ticket_subject}', 'communitydesk' ),
				'body'        => __( '<p><strong>{requester_name}</strong> replied to the ticket.</p>{message}<p><a href="{admin_ticket_url}">Open the ticket</a></p>', 'communitydesk' ),
			),
			'ticket_assigned'      => array(
				'label'       => __( 'Ticket assigned', 'communitydesk' ),
				'description' => __( 'Sent to an agent when a ticket is assigned to them.', 'communitydesk' ),
				'recipient'   => 'agent',
				'subject'     => __( 'Ticket [{ticket_id}] was assigned to you', 'communitydesk' ),
				'body'        => __( '<p>Hi {agent_name},</p><p>The ticket <strong>{ticket_subject}</strong> from {requester_name} is now assigned to you.</p><p><a href="{admin_ticket_url}">Open the ticket</a></p>', 'communitydesk' ),
			),
			'private_note'         => array(
				'label'       => __( 'Private note', 'communitydesk' ),
				'description' => __( 'Sent to the assigned agent and followers when a teammate adds a private note.', 'communitydesk' ),
				'recipient'   => 'agent',
				'subject'     => __( 'Note on [{ticket_id}] {ticket_subject}', 'communitydesk' ),
				'body'        => __( '<p><strong>{author_name}</strong> added a private note.</p>{message}<p><a href="{admin_ticket_url}">Open the ticket</a></p>', 'communitydesk' ),
			),
		);

		/**
		 * Filters the email templates. Add a key to register a new template that admins can edit,
		 * then send it with communitydesk_send_template(). Each template needs label, description,
		 * recipient (customer or agent), subject and body.
		 *
		 * @param array $definitions Templates keyed by id.
		 */
		return apply_filters( 'communitydesk_email_definitions', $definitions );
	}

	/**
	 * Placeholders with a short description.
	 *
	 * @param string $key Template key, for only the placeholders that have a value in that template.
	 * @return array
	 */
	public static function placeholders( $key = '' ) {
		$placeholders = array(
			'{brand_name}'       => __( 'Brand name from settings', 'communitydesk' ),
			'{site_name}'        => __( 'Site title', 'communitydesk' ),
			'{ticket_id}'        => __( 'Ticket ID', 'communitydesk' ),
			'{ticket_subject}'   => __( 'Ticket subject', 'communitydesk' ),
			'{ticket_status}'    => __( 'Ticket status', 'communitydesk' ),
			'{ticket_priority}'  => __( 'Ticket priority', 'communitydesk' ),
			'{requester_name}'   => __( 'Requester name', 'communitydesk' ),
			'{requester_email}'  => __( 'Requester email', 'communitydesk' ),
			'{agent_name}'       => __( 'Assigned agent, empty when nobody is assigned. In emails to the team, the person who gets the email', 'communitydesk' ),
			'{author_name}'      => __( 'Who wrote the message', 'communitydesk' ),
			'{message}'          => __( 'Message content', 'communitydesk' ),
			'{ticket_url}'       => __( 'Customer link to the ticket', 'communitydesk' ),
			'{admin_ticket_url}' => __( 'Admin link to the ticket', 'communitydesk' ),
			'{rating_good_url}'  => __( 'Link to rate Good', 'communitydesk' ),
			'{rating_bad_url}'   => __( 'Link to rate Bad', 'communitydesk' ),
			'{ticket_list}'      => __( 'List of ticket links, Ticket links email only', 'communitydesk' ),
		);

		/**
		 * Filters the placeholders listed in the template editor. Fill the values with communitydesk_email_vars.
		 *
		 * @param array $placeholders Descriptions keyed by placeholder, for example {order_id}.
		 */
		$placeholders = apply_filters( 'communitydesk_email_placeholders', $placeholders );

		if ( 'ticket_links' === $key ) {
			// This email is about several tickets, see send_ticket_links().
			return array_intersect_key( $placeholders, array_flip( array( '{brand_name}', '{site_name}', '{requester_email}', '{ticket_list}' ) ) );
		}
		if ( $key ) {
			unset( $placeholders['{ticket_list}'] );
		}
		if ( in_array( $key, array( 'ticket_solved', 'ticket_assigned' ), true ) ) {
			unset( $placeholders['{message}'] );
		}
		return $placeholders;
	}

	/**
	 * Templates merged with saved changes.
	 *
	 * @return array
	 */
	public static function templates() {
		$saved = (array) get_option( 'cdesk_email_templates', array() );
		$out   = array();
		foreach ( self::definitions() as $key => $def ) {
			$custom      = isset( $saved[ $key ] ) && is_array( $saved[ $key ] ) ? $saved[ $key ] : array();
			$out[ $key ] = array(
				'key'         => $key,
				'label'       => $def['label'],
				'description' => $def['description'],
				'recipient'   => $def['recipient'],
				'enabled'     => isset( $custom['enabled'] ) ? (bool) $custom['enabled'] : true,
				'subject'     => isset( $custom['subject'] ) ? $custom['subject'] : $def['subject'],
				'body'        => isset( $custom['body'] ) ? $custom['body'] : $def['body'],
				'default'     => array(
					'subject' => $def['subject'],
					'body'    => $def['body'],
				),
			);
		}
		return $out;
	}

	/**
	 * Save one template.
	 *
	 * @param string $key     Template key.
	 * @param array  $input   enabled, subject, body.
	 * @return bool
	 */
	public static function save_template( $key, $input ) {
		if ( ! isset( self::definitions()[ $key ] ) ) {
			return false;
		}
		$saved         = (array) get_option( 'cdesk_email_templates', array() );
		$saved[ $key ] = array(
			'enabled' => ! empty( $input['enabled'] ),
			'subject' => sanitize_text_field( $input['subject'] ?? '' ),
			'body'    => wp_kses_post( $input['body'] ?? '' ),
		);
		update_option( 'cdesk_email_templates', $saved );
		return true;
	}

	/* ---------------------------------------------------------------- */
	/* Triggers                                                         */
	/* ---------------------------------------------------------------- */

	/**
	 * Send a customer template to the requester (and CC for replies).
	 *
	 * @param object $ticket Ticket row.
	 * @param string $key    Template key.
	 * @param array  $extra  message, attachments.
	 * @return bool
	 */
	public static function to_customer( $ticket, $key, $extra = array() ) {
		$template = self::templates()[ $key ] ?? null;
		if ( ! $template || ! $template['enabled'] ) {
			return false;
		}
		$to = array( $ticket->requester_email );
		if ( 'agent_reply' === $key ) {
			$cc = json_decode( (string) $ticket->cc, true );
			$to = array_merge( $to, is_array( $cc ) ? $cc : array() );
		}
		$vars = self::vars( $ticket, $extra );
		$sent = self::send( $to, $template, $vars, $extra['attachments'] ?? array(), $ticket );

		// Automated messages are shown in the ticket history, like a rule firing.
		if ( 'agent_reply' !== $key ) {
			$body = self::render_body( $template['body'], $vars );
			Tickets::log_auto_message( $ticket->id, $body );
			/* translators: 1: template name, 2: requester name */
			Tickets::log_event( $ticket->id, sprintf( __( 'Rule %1$s sent message to %2$s.', 'communitydesk' ), '<b>' . esc_html( $template['label'] ) . '</b>', '<b>' . esc_html( $ticket->requester_name ? $ticket->requester_name : $ticket->requester_email ) . '</b>' ), false );
		}
		return $sent;
	}

	/**
	 * Send an agent template to one team member.
	 *
	 * @param object $ticket  Ticket row.
	 * @param int    $user_id User id.
	 * @param string $key     Template key.
	 * @param array  $extra   Extra vars.
	 * @return bool
	 */
	public static function to_agent( $ticket, $user_id, $key, $extra = array() ) {
		return self::to_agents( $ticket, array( $user_id ), $key, $extra );
	}

	/**
	 * Notify the team of a new ticket.
	 *
	 * @param object $ticket  Ticket row.
	 * @param string $message Message HTML.
	 */
	public static function new_ticket_to_agents( $ticket, $message ) {
		if ( ! Settings::get()['notify_agents'] ) {
			return;
		}
		self::to_agents( $ticket, self::team_member_ids( $ticket ), 'new_ticket_agents', array( 'message' => $message ) );
	}

	/**
	 * Notify the assigned agent and followers of a customer reply.
	 *
	 * @param object $ticket  Ticket row.
	 * @param string $message Message HTML.
	 */
	public static function customer_reply_to_agents( $ticket, $message ) {
		$ids = Util::unpack_list( $ticket->followers );
		if ( $ticket->agent_id ) {
			$ids[] = $ticket->agent_id;
		} elseif ( Settings::get()['notify_agents'] ) {
			$ids = array_merge( $ids, self::team_member_ids( $ticket ) );
		}
		self::to_agents( $ticket, $ids, 'customer_reply_agent', array( 'message' => $message ) );
	}

	/**
	 * Notify the assigned agent and followers of a private note, except its author.
	 *
	 * @param object $ticket  Ticket row.
	 * @param string $message Message HTML.
	 */
	public static function note_to_followers( $ticket, $message ) {
		$ids   = Util::unpack_list( $ticket->followers );
		$ids[] = $ticket->agent_id;
		$ids   = array_diff( array_map( 'intval', $ids ), array( 0, get_current_user_id() ) );
		self::to_agents( $ticket, $ids, 'private_note', array( 'message' => $message ) );
	}

	/**
	 * Members of the ticket's team, or every agent when the team is empty.
	 *
	 * @param object $ticket Ticket row.
	 * @return array
	 */
	private static function team_member_ids( $ticket ) {
		$team = Settings::team( $ticket->team_id );
		if ( $team && $team['members'] ) {
			return $team['members'];
		}
		return wp_list_pluck( Team::agents(), 'id' );
	}

	/**
	 * Send an agent template to a list of users.
	 *
	 * @param object $ticket Ticket row.
	 * @param array  $ids    User ids.
	 * @param string $key    Template key.
	 * @param array  $extra  Extra vars.
	 * @return bool
	 */
	private static function to_agents( $ticket, $ids, $key, $extra = array() ) {
		$template = self::templates()[ $key ] ?? null;
		if ( ! $template || ! $template['enabled'] ) {
			return false;
		}
		$sent = false;
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$user = $id ? get_userdata( $id ) : null;
			if ( $user && Team::is_agent( $id ) ) {
				$sent = self::send( array( $user->user_email ), $template, self::vars( $ticket, $extra, $user ) ) || $sent;
			}
		}
		return $sent;
	}

	/* ---------------------------------------------------------------- */
	/* Rendering                                                        */
	/* ---------------------------------------------------------------- */

	/**
	 * Placeholder values for a ticket.
	 *
	 * @param object        $ticket    Ticket row.
	 * @param array         $extra     message.
	 * @param \WP_User|null $recipient Agent receiving the email.
	 * @return array
	 */
	public static function vars( $ticket, $extra = array(), $recipient = null ) {
		$settings = Settings::get();
		$agent    = $ticket->agent_id ? get_userdata( $ticket->agent_id ) : null;
		$author   = wp_get_current_user();
		$portal   = Tickets::portal_url( $ticket );
		$vars     = array(
			'{brand_name}'       => $settings['brand_name'],
			'{site_name}'        => get_bloginfo( 'name' ),
			'{ticket_id}'        => $ticket->ticket_key,
			'{ticket_subject}'   => $ticket->subject,
			'{ticket_status}'    => Settings::statuses()[ $ticket->status ] ?? $ticket->status,
			'{ticket_priority}'  => Settings::priorities()[ $ticket->priority ] ?? $ticket->priority,
			'{requester_name}'   => $ticket->requester_name ? $ticket->requester_name : __( 'there', 'communitydesk' ),
			'{requester_email}'  => $ticket->requester_email,
			'{agent_name}'       => $recipient ? $recipient->display_name : ( $agent ? Team::public_name( $agent->ID ) : '' ),
			'{author_name}'      => $author->ID ? ( $recipient ? $author->display_name : Team::public_name( $author->ID ) ) : $ticket->requester_name,
			'{message}'          => $extra['message'] ?? '',
			'{ticket_url}'       => $portal,
			'{admin_ticket_url}' => Tickets::admin_url( $ticket ),
			'{rating_good_url}'  => add_query_arg( 'cdesk_rate', 'good', $portal ) . '#cdesk-rate',
			'{rating_bad_url}'   => add_query_arg( 'cdesk_rate', 'bad', $portal ) . '#cdesk-rate',
		);

		/**
		 * Filters placeholder values for a ticket email. Values are escaped when the body is rendered,
		 * keys ending in _url} are escaped as links.
		 *
		 * @param array         $vars      Values keyed by placeholder.
		 * @param object        $ticket    Ticket row.
		 * @param array         $extra     Extra data, message holds the message HTML.
		 * @param \WP_User|null $recipient Agent receiving the email, null for customers.
		 */
		return apply_filters( 'communitydesk_email_vars', $vars, $ticket, $extra, $recipient );
	}

	/**
	 * Fill a body template. Values are escaped, the message is already clean HTML.
	 *
	 * @param string $body Template.
	 * @param array  $vars Values.
	 * @return string
	 */
	public static function render_body( $body, $vars ) {
		$safe = array();
		foreach ( $vars as $key => $value ) {
			if ( '{message}' === $key || '{ticket_list}' === $key ) {
				$safe[ $key ] = Util::clean_html( $value );
			} elseif ( false !== strpos( $key, '_url}' ) ) {
				$safe[ $key ] = esc_url( $value );
			} else {
				$safe[ $key ] = esc_html( $value );
			}
		}
		return wp_kses_post( strtr( $body, $safe ) );
	}

	/**
	 * Fill a subject template.
	 *
	 * @param string $subject Template.
	 * @param array  $vars    Values.
	 * @return string
	 */
	public static function render_subject( $subject, $vars ) {
		return sanitize_text_field( strtr( $subject, $vars ) );
	}

	/**
	 * Wrap a body in the email layout.
	 *
	 * @param string $content Body HTML.
	 * @return string
	 */
	public static function layout( $content ) {
		$settings = Settings::get();
		$accent   = Branding::accent();
		$logo     = Branding::logo_url();
		$footer   = '' !== $settings['email_footer'] ? $settings['email_footer'] : $settings['brand_name'];
		$header   = $logo
			? '<p style="margin:0 0 24px"><img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $settings['brand_name'] ) . '" style="max-height:40px;max-width:200px;border:0"></p>'
			: '';
		$content  = str_replace(
			array( '<a ', '<hr>', '<hr />' ),
			array( '<a style="color:' . esc_attr( $accent ) . '" ', '<hr style="border:0;border-top:1px solid #eeeeee;margin:24px 0">', '<hr style="border:0;border-top:1px solid #eeeeee;margin:24px 0">' ),
			$content
		);
		// Plain on purpose, like an email written by a person. No box and no borders.
		$html = '<!DOCTYPE html><html><body style="margin:0;padding:24px 16px;background:#ffffff;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#1f2937;font-size:15px;line-height:1.6">'
			. '<div style="max-width:600px">'
			. $header
			. $content
			. '<p style="margin:32px 0 0;color:#6b7280;font-size:12px">' . nl2br( esc_html( $footer ) ) . '</p></div></body></html>';

		/**
		 * Filters the full HTML of every email. Use it to replace the layout with your own design.
		 *
		 * @param string $html    Full email HTML.
		 * @param string $content Body HTML inside the layout.
		 */
		return apply_filters( 'communitydesk_email_html', $html, $content );
	}

	/**
	 * Send a rendered template.
	 *
	 * @param array $to          Recipients.
	 * @param array $template    Template.
	 * @param array $vars        Values.
	 * @param array $attachments Attachments shown as links.
	 * @param object|null $ticket Ticket the customer can answer by email.
	 * @return bool
	 */
	public static function send( $to, $template, $vars, $attachments = array(), $ticket = null ) {
		$body = self::render_body( $template['body'], $vars );
		if ( $attachments ) {
			$links = '';
			foreach ( $attachments as $file ) {
				$links .= '<li><a href="' . esc_url( $file['url'] ) . '">' . esc_html( $file['name'] ) . '</a></li>';
			}
			$body .= '<p style="margin-bottom:4px"><strong>' . esc_html__( 'Attachments', 'communitydesk' ) . '</strong></p><ul>' . $links . '</ul>';
		}
		$settings = Settings::get();
		$from     = sanitize_email( $settings['from_email'] );
		$headers  = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( is_email( $from ) ) {
			$headers[] = sprintf( 'From: %s <%s>', str_replace( array( '<', '>', '"', "\r", "\n" ), '', $settings['from_name'] ), $from );
		}
		$key = $template['key'] ?? '';
		if ( 'agent_reply' !== $key ) {
			// Stops out of office replies to emails nobody wrote.
			$headers[] = 'Auto-Submitted: auto-generated';
			$headers[] = 'X-Auto-Response-Suppress: All';
		}
		$email_id = '';
		if ( $ticket && Mailbox::connected() ) {
			$body      = self::reply_line() . $body;
			$headers[] = 'Reply-To: ' . Mailbox::address();
			// Both ids end up in the headers of the reply. A mail service may replace the first one.
			$email_id  = Mailbox::thread_id( $ticket, strtolower( wp_generate_password( 12, false ) ) );
			$headers[] = 'References: ' . Mailbox::thread_id( $ticket );
		}
		$to = array_values( array_unique( array_filter( array_map( 'sanitize_email', $to ), 'is_email' ) ) );
		if ( ! $to ) {
			return false;
		}

		/**
		 * Filters an email right before it is sent. Return false to cancel it.
		 *
		 * @param array|false $email    to, subject, html and headers.
		 * @param array       $template The template, key holds its id.
		 * @param array       $vars     Placeholder values.
		 */
		$email = apply_filters(
			'communitydesk_email',
			array(
				'to'      => $to,
				'subject' => self::render_subject( $template['subject'], $vars ),
				'html'    => self::layout( $body ),
				'headers' => $headers,
			),
			$template,
			$vars
		);
		if ( ! $email ) {
			return false;
		}
		$set_id = function ( $mailer ) use ( $email_id ) {
			if ( $email_id ) {
				$mailer->MessageID = $email_id; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Name from PHPMailer.
			}
		};
		add_action( 'phpmailer_init', $set_id );
		$sent = wp_mail( $email['to'], $email['subject'], $email['html'], $email['headers'] );
		remove_action( 'phpmailer_init', $set_id );

		/**
		 * Fires after an email is handed to wp_mail.
		 *
		 * @param bool  $sent     Whether wp_mail accepted it.
		 * @param array $email    to, subject, html and headers.
		 * @param array $template The template.
		 */
		do_action( 'communitydesk_email_sent', $sent, $email, $template );
		return $sent;
	}

	/**
	 * Line above an email that can be answered. The text below it is cut from replies,
	 * Mail_Parser::split_reply() finds it by the ## at both ends.
	 *
	 * @return string
	 */
	private static function reply_line() {
		return '<p style="margin-top:0;color:#9ca3af;font-size:12px">## ' . esc_html__( 'Write above this line to reply by email', 'communitydesk' ) . ' ##</p>';
	}

	/**
	 * Placeholder values for previews and test emails.
	 *
	 * @return array
	 */
	public static function sample_vars() {
		$user   = wp_get_current_user();
		$portal = Settings::get()['portal_page'] ? get_permalink( Settings::get()['portal_page'] ) : home_url( '/' );
		return array(
			'{brand_name}'       => Settings::get()['brand_name'],
			'{site_name}'        => get_bloginfo( 'name' ),
			'{ticket_id}'        => 'AB12CD',
			'{ticket_subject}'   => __( 'I need help with my account', 'communitydesk' ),
			'{ticket_status}'    => __( 'Open', 'communitydesk' ),
			'{ticket_priority}'  => __( 'Medium', 'communitydesk' ),
			'{requester_name}'   => 'Jane Cooper',
			'{requester_email}'  => 'jane@example.com',
			'{agent_name}'       => Team::public_name( $user->ID ),
			'{author_name}'      => Team::public_name( $user->ID ),
			'{message}'          => '<p>' . __( 'This is an example message so you can see how the email looks.', 'communitydesk' ) . '</p>',
			'{ticket_url}'       => $portal,
			'{admin_ticket_url}' => admin_url( 'admin.php?page=communitydesk' ),
			'{rating_good_url}'  => $portal,
			'{rating_bad_url}'   => $portal,
			'{ticket_list}'      => '<ul><li><a href="' . esc_url( $portal ) . '">' . esc_html__( 'I need help with my account', 'communitydesk' ) . '</a> (AB12CD)</li></ul>',
		);
	}

	/**
	 * Email someone the private links of their tickets.
	 *
	 * @param string $email   Requester email.
	 * @param array  $tickets Ticket rows.
	 * @return bool
	 */
	public static function send_ticket_links( $email, $tickets ) {
		$template = self::templates()['ticket_links'];
		if ( ! $template['enabled'] || ! $tickets ) {
			return false;
		}
		$statuses = Settings::statuses();
		$list     = '<ul>';
		foreach ( $tickets as $ticket ) {
			$list .= sprintf(
				'<li><a href="%1$s">%2$s</a> (%3$s, %4$s)</li>',
				esc_url( Tickets::portal_url( $ticket ) ),
				esc_html( $ticket->subject ),
				esc_html( $ticket->ticket_key ),
				esc_html( $statuses[ $ticket->status ] ?? $ticket->status )
			);
		}
		$list .= '</ul>';
		$vars                    = array_fill_keys( array_keys( self::placeholders() ), '' );
		$vars['{brand_name}']    = Settings::get()['brand_name'];
		$vars['{site_name}']     = get_bloginfo( 'name' );
		$vars['{requester_email}'] = $email;
		$vars['{ticket_list}']   = $list;
		return self::send( array( $email ), $template, $vars );
	}
}
