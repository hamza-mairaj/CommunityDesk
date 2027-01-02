<?php
/**
 * Replies and tickets by email.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Checks a connected mailbox and adds its emails to tickets.
 *
 * The sender of an email is easy to fake, so it never decides alone. A reply is added right away
 * only when it carries a secret of the ticket and comes from someone on the ticket. If only one
 * of the two is true, it waits for an agent.
 */
class Mailbox {

	const OPTION = 'cdesk_mailbox';
	const STATE  = 'cdesk_mailbox_state';
	const LOCK   = 'cdesk_mailbox_lock';
	const HOOK   = 'cdesk_check_mailbox';

	// Emails handled in one check, and accepted from one sender in an hour.
	const BATCH        = 25;
	const MAX_PER_HOUR = 20;

	/**
	 * Mail client used instead of a real connection, for tests.
	 *
	 * @var object|null
	 */
	public static $client = null;

	/**
	 * Hook into WordPress.
	 */
	public function register() {
		add_filter( 'cron_schedules', array( $this, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Customers wait for the answer.
		add_action( self::HOOK, array( __CLASS__, 'check' ) );
		add_action( 'init', array( $this, 'schedule' ) );
	}

	/**
	 * Add the one minute interval.
	 *
	 * @param array $schedules Intervals.
	 * @return array
	 */
	public function schedules( $schedules ) {
		$schedules['cdesk_minute'] = array(
			'interval' => MINUTE_IN_SECONDS,
			'display'  => __( 'Every minute', 'communitydesk' ),
		);
		return $schedules;
	}

	/**
	 * Keep the check scheduled while a mailbox is connected.
	 */
	public function schedule() {
		if ( self::connected() && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time(), 'cdesk_minute', self::HOOK );
		}
	}

	/* ---------------------------------------------------------------- */
	/* Connection                                                       */
	/* ---------------------------------------------------------------- */

	/**
	 * Providers with a known server.
	 *
	 * @return array label and host keyed by provider. An empty host is typed by the admin.
	 */
	public static function providers() {
		return array(
			'zoho_pro' => array(
				'label' => __( 'Zoho Mail with your own domain', 'communitydesk' ),
				'host'  => 'imappro.zoho.com',
			),
			'zoho'     => array(
				'label' => __( 'Zoho Mail, personal address', 'communitydesk' ),
				'host'  => 'imap.zoho.com',
			),
			'gmail'    => array(
				'label' => __( 'Gmail and Google Workspace', 'communitydesk' ),
				'host'  => 'imap.gmail.com',
			),
			'custom'   => array(
				'label' => __( 'Web host or other provider', 'communitydesk' ),
				'host'  => '',
			),
		);
	}

	/**
	 * Saved connection.
	 *
	 * @return array Empty when no mailbox is connected.
	 */
	private static function config() {
		$config = get_option( self::OPTION, array() );
		return is_array( $config ) && ! empty( $config['address'] ) ? $config : array();
	}

	/**
	 * Is a mailbox connected.
	 *
	 * @return bool
	 */
	public static function connected() {
		return (bool) self::config();
	}

	/**
	 * Address customers write to.
	 *
	 * @return string Empty when no mailbox is connected.
	 */
	public static function address() {
		return self::config()['address'] ?? '';
	}

	/**
	 * What the Settings screen shows. Never the password.
	 *
	 * @return array
	 */
	public static function summary() {
		$config = self::config();
		$state  = (array) get_option( self::STATE, array() );
		return array(
			'connected'   => (bool) $config,
			'providers'   => self::providers(),
			'provider'    => $config['provider'] ?? 'zoho_pro',
			'host'        => $config['host'] ?? '',
			'address'     => $config['address'] ?? '',
			'username'    => $config['username'] ?? '',
			'new_tickets' => (bool) ( $config['new_tickets'] ?? true ),
			'checked_at'  => empty( $state['checked_at'] ) ? null : gmdate( 'c', $state['checked_at'] ),
			'error'       => $config ? (string) ( $state['error'] ?? '' ) : '',
		);
	}

	/**
	 * Test a mailbox and save it when it works. Only emails that arrive from now on are read.
	 *
	 * @param array $input provider, host, address, username, password and new_tickets.
	 * @return true|\WP_Error
	 */
	public static function connect( $input ) {
		$providers = self::providers();
		$provider  = isset( $providers[ $input['provider'] ?? '' ] ) ? $input['provider'] : 'custom';
		$host      = $providers[ $provider ]['host'] ? $providers[ $provider ]['host'] : strtolower( trim( (string) ( $input['host'] ?? '' ) ) );
		$address   = sanitize_email( (string) ( $input['address'] ?? '' ) );
		$username  = trim( (string) ( $input['username'] ?? '' ) );
		$username  = '' !== $username ? $username : $address;
		$password  = trim( (string) ( $input['password'] ?? '' ) );
		if ( ! is_email( $address ) ) {
			return new \WP_Error( 'communitydesk_email', __( 'Please enter a valid email address.', 'communitydesk' ), array( 'status' => 400 ) );
		}
		if ( ! preg_match( '/^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z][a-z0-9-]+$/', $host ) ) {
			return new \WP_Error( 'cdesk_mailbox', __( 'Please enter the name of the IMAP server, for example imap.example.com.', 'communitydesk' ), array( 'status' => 400 ) );
		}
		if ( '' === $password ) {
			return new \WP_Error( 'cdesk_mailbox', __( 'Please enter the password.', 'communitydesk' ), array( 'status' => 400 ) );
		}
		if ( 'gmail' === $provider ) {
			// Google shows app passwords with spaces that do not belong to them.
			$password = str_replace( ' ', '', $password );
		}
		$config = array(
			'provider'    => $provider,
			'host'        => $host,
			'address'     => $address,
			'username'    => $username,
			'password'    => self::encrypt( $password ),
			'new_tickets' => empty( $input['new_tickets'] ) ? 0 : 1,
		);

		$client = self::open( $config );
		$box    = is_wp_error( $client ) ? $client : $client->open_inbox();
		if ( ! is_wp_error( $client ) ) {
			$client->close();
		}
		if ( is_wp_error( $box ) ) {
			$box->add_data( array( 'status' => 400 ) );
			return $box;
		}
		// The same mailbox with a new password goes on where it stopped.
		$old   = self::config();
		$state = (array) get_option( self::STATE, array() );
		$same  = $old && $old['host'] === $host && $old['username'] === $username && ( $state['validity'] ?? 0 ) === $box['validity'];
		update_option( self::OPTION, $config, false );
		self::save_state(
			array(
				'validity'   => $box['validity'],
				'last'       => $same ? $state['last'] : $box['next'] - 1,
				'checked_at' => time(),
			)
		);
		( new self() )->schedule();
		return true;
	}

	/**
	 * Use a new password for the connected mailbox.
	 *
	 * @param string $password Password.
	 * @return true|\WP_Error
	 */
	public static function set_password( $password ) {
		return self::connect( array( 'password' => $password ) + self::config() );
	}

	/**
	 * Choose whether new emails open tickets.
	 *
	 * @param bool $enabled On or off.
	 */
	public static function set_new_tickets( $enabled ) {
		$config = self::config();
		if ( $config ) {
			$config['new_tickets'] = $enabled ? 1 : 0;
			update_option( self::OPTION, $config, false );
		}
	}

	/**
	 * Forget the mailbox and its password.
	 */
	public static function disconnect() {
		delete_option( self::OPTION );
		delete_option( self::STATE );
		self::unschedule();
	}

	/**
	 * Stop the scheduled check, also when the plugin is deactivated.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Connect and sign in.
	 *
	 * @param array $config Connection.
	 * @return object|\WP_Error Mail client.
	 */
	private static function open( $config ) {
		$password = self::decrypt( $config['password'] );
		if ( '' === $password ) {
			return new \WP_Error( 'cdesk_imap_login', __( 'The saved password can no longer be read, because the security keys of this site changed. Connect the mailbox again.', 'communitydesk' ) );
		}
		$client = self::$client ? self::$client : Imap::connect( $config['host'] );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$login = $client->login( $config['username'], $password );
		if ( is_wp_error( $login ) ) {
			$client->close();
			return $login;
		}
		return $client;
	}

	/**
	 * Key for the saved password, from the security keys in wp-config.php. A copy of
	 * the database alone does not reveal the password.
	 *
	 * @return string
	 */
	private static function key() {
		return hash( 'sha256', 'cdesk_mailbox|' . wp_salt( 'auth' ), true );
	}

	/**
	 * Encrypt the password.
	 *
	 * @param string $text Password.
	 * @return string
	 */
	private static function encrypt( $text ) {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $text, $nonce, self::key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Stores bytes as text.
	}

	/**
	 * Decrypt the password.
	 *
	 * @param string $text Encrypted password.
	 * @return string Empty when it cannot be read.
	 */
	private static function decrypt( $text ) {
		$bytes = (string) base64_decode( (string) $text ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Stores bytes as text.
		if ( strlen( $bytes ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return '';
		}
		return (string) sodium_crypto_secretbox_open( substr( $bytes, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $bytes, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );
	}

	/* ---------------------------------------------------------------- */
	/* Checking                                                         */
	/* ---------------------------------------------------------------- */

	/**
	 * Read new emails.
	 *
	 * @param bool $now Also check while waiting after an error.
	 * @return true|\WP_Error
	 */
	public static function check( $now = false ) {
		$config = self::config();
		$state  = (array) get_option( self::STATE, array() );
		if ( ! $config || ( ! $now && time() < ( $state['retry_at'] ?? 0 ) ) || ! self::lock() ) {
			return true;
		}
		// Emails come from customers, also when a team member starts the check.
		$user = get_current_user_id();
		wp_set_current_user( 0 );
		$result = self::read( $config, $state );
		wp_set_current_user( $user );
		delete_option( self::LOCK );

		// Read again, handling emails moves the marker.
		$state               = (array) get_option( self::STATE, array() );
		$state['checked_at'] = time();
		$state['error']      = is_wp_error( $result ) ? $result->get_error_message() : '';
		$state['failures']   = is_wp_error( $result ) ? ( $state['failures'] ?? 0 ) + 1 : 0;
		// Wait longer after each error, up to an hour. Many wrong logins can lock an account.
		$state['retry_at']   = $state['failures'] ? time() + min( HOUR_IN_SECONDS, MINUTE_IN_SECONDS * pow( 2, min( 6, $state['failures'] ) ) ) : 0;
		// Disconnected in the meantime.
		if ( self::connected() ) {
			self::save_state( $state );
		}
		return $result;
	}

	/**
	 * Read the emails after the last one handled.
	 *
	 * @param array $config Connection.
	 * @param array $state  State.
	 * @return true|\WP_Error
	 */
	private static function read( $config, $state ) {
		$client = self::open( $config );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$box = $client->open_inbox();
		if ( is_wp_error( $box ) ) {
			$client->close();
			return $box;
		}
		if ( $box['validity'] !== ( $state['validity'] ?? 0 ) ) {
			// The server renumbered its emails. Start with the ones that arrive from now on.
			$state['validity'] = $box['validity'];
			$state['last']     = $box['next'] - 1;
			self::save_state( $state );
		}
		$uids = $client->after( $state['last'] );
		if ( is_wp_error( $uids ) ) {
			$client->close();
			return $uids;
		}
		foreach ( array_slice( $uids, 0, self::BATCH ) as $uid ) {
			// An email that broke three checks is skipped, so it cannot block the ones after it.
			$tries          = ( $state['trying'] ?? 0 ) === $uid ? $state['tries'] + 1 : 1;
			$state['tries']  = $tries;
			$state['trying'] = $uid;
			self::save_state( $state );
			if ( $tries <= 3 ) {
				$raw = $client->fetch( $uid );
				if ( is_wp_error( $raw ) ) {
					if ( 'cdesk_imap_connect' === $raw->get_error_code() ) {
						// The connection was lost, nothing is wrong with the email.
						$state['trying'] = 0;
						self::save_state( $state );
					}
					$client->close();
					return $raw;
				}
				$result = '' === $raw ? 'ignored' : self::receive( $raw );
				if ( is_wp_error( $result ) && 'cdesk_db' === $result->get_error_code() ) {
					$client->close();
					return $result;
				}
			}
			$state['last'] = $uid;
			self::save_state( $state );
		}
		$client->close();
		return true;
	}

	/**
	 * Save the state.
	 *
	 * @param array $state State.
	 */
	private static function save_state( $state ) {
		update_option( self::STATE, $state, false );
	}

	/**
	 * Only one check at a time, so no email is added twice.
	 *
	 * @return bool
	 */
	private static function lock() {
		global $wpdb;
		// Left behind by a check that crashed.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value < %d", self::LOCK, time() - 10 * MINUTE_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		// Written straight to the database, options in the cache are not safe for a lock.
		return (bool) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK, time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/* ---------------------------------------------------------------- */
	/* Emails                                                           */
	/* ---------------------------------------------------------------- */

	/**
	 * Id that links the replies to an email to its ticket. It changes when the requester changes.
	 *
	 * @param object $ticket Ticket row.
	 * @param string $unique Makes the id of one email unique. Without it the id stays under
	 *                       47 characters, the mailer garbles a longer References header.
	 * @return string
	 */
	public static function thread_id( $ticket, $unique = '' ) {
		$host = $unique ? wp_parse_url( home_url(), PHP_URL_HOST ) : '';
		return '<cdesk.' . $ticket->ticket_key . '.' . self::code( $ticket ) . ( $unique ? '.' . $unique : '' ) . '@' . ( $host ? $host : 'cdesk' ) . '>';
	}

	/**
	 * Secret code of a ticket for emails.
	 *
	 * @param object $ticket Ticket row.
	 * @return string
	 */
	private static function code( $ticket ) {
		return substr( hash_hmac( 'sha256', 'cdesk_email|' . $ticket->id . '|' . $ticket->access_token, wp_salt( 'auth' ) ), 0, 24 );
	}

	/**
	 * Add one raw email to the help desk.
	 *
	 * @param string $raw Raw email.
	 * @return string|\WP_Error reply, held, ticket or ignored.
	 */
	public static function receive( $raw ) {
		$mail = Mail_Parser::parse( $raw );
		if ( ! is_email( $mail['from_email'] ) || self::is_automatic( $mail ) ) {
			return 'ignored';
		}
		$id = $mail['headers']['message-id'][0] ?? '';
		// Hashed, because a message id can be longer than the column.
		$mail['email_id'] = md5( '' !== $id ? $id : $raw );
		if ( Tickets::has_email( $mail['email_id'] ) || ! self::within_limit( $mail['from_email'], 'in', self::MAX_PER_HOUR, HOUR_IN_SECONDS ) ) {
			return 'ignored';
		}

		/**
		 * Filters an email before it is added to the help desk. Return false to ignore it, for example for a spam check.
		 *
		 * @param array $mail from_email, from_name, subject, text, html, files (name and content) and headers.
		 */
		$mail = apply_filters( 'communitydesk_incoming_email', $mail );
		if ( ! $mail ) {
			return 'ignored';
		}

		$ticket = self::find_by_secret( $mail );
		$secret = (bool) $ticket;
		if ( ! $ticket && preg_match( '/\[([A-Z0-9]{6})\]/', $mail['subject'], $m ) ) {
			$ticket = Tickets::get_by_key( $m[1] );
		}
		$known = $ticket && self::is_on_ticket( $ticket, $mail['from_email'] );

		// A team member who replies to a notification. Nobody would see that it went nowhere.
		$member = get_user_by( 'email', $mail['from_email'] );
		if ( $ticket && ! $known && $member && Team::is_agent( $member->ID ) ) {
			self::answer(
				$mail['from_email'],
				__( 'Your reply was not added to the ticket', 'communitydesk' ),
				'<p>' . __( 'Replies to help desk notifications are not added to the ticket. <a href="{page_url}">Open the ticket</a> to answer the customer.', 'communitydesk' ) . '</p>',
				Tickets::admin_url( $ticket )
			);
			return 'ignored';
		}
		if ( $ticket && ( $secret || $known ) ) {
			return 'spam' === $ticket->folder ? 'ignored' : self::add_reply( $ticket, $mail, $secret && $known );
		}
		return self::add_ticket( $mail );
	}

	/**
	 * Ticket whose secret is in the email. Mail apps copy the id of our email into the headers of a
	 * reply. Some mail services replace that id, then the private link in the quoted text counts.
	 *
	 * @param array $mail Email.
	 * @return object|null
	 */
	private static function find_by_secret( $mail ) {
		$ids = implode( ' ', array_merge( $mail['headers']['in-reply-to'] ?? array(), $mail['headers']['references'] ?? array() ) );
		preg_match_all( '/<cdesk\.([A-Z0-9]+)\.([a-f0-9]{24})[.@]/i', $ids, $found, PREG_SET_ORDER );
		// The newest id is last.
		foreach ( array_slice( array_reverse( $found ), 0, 5 ) as $m ) {
			$ticket = Tickets::get_by_key( strtoupper( $m[1] ) );
			if ( $ticket && hash_equals( self::code( $ticket ), strtolower( $m[2] ) ) ) {
				return $ticket;
			}
		}
		preg_match_all( '/cdesk_ticket(?:=|%3D)([A-Z0-9]+)(?:&|&amp;|&#0?38;|%26)cdesk_token(?:=|%3D)([A-Za-z0-9]+)/', $mail['text'] . ' ' . $mail['html'], $found, PREG_SET_ORDER );
		foreach ( array_slice( $found, 0, 5 ) as $m ) {
			$ticket = Tickets::get_by_key( $m[1] );
			if ( Tickets::check_token( $ticket, $m[2] ) ) {
				return $ticket;
			}
		}
		return null;
	}

	/**
	 * Is this the requester or a person in CC.
	 *
	 * @param object $ticket Ticket row.
	 * @param string $email  Sender.
	 * @return bool
	 */
	private static function is_on_ticket( $ticket, $email ) {
		$people = array_merge( array( $ticket->requester_email ), (array) json_decode( (string) $ticket->cc, true ) );
		return in_array( strtolower( $email ), array_map( 'strtolower', array_filter( $people ) ), true );
	}

	/**
	 * Sent by a machine: bounces, out of office replies, newsletters and our own emails.
	 * Answering them could go on forever.
	 *
	 * @param array $mail Email.
	 * @return bool
	 */
	private static function is_automatic( $mail ) {
		$headers = $mail['headers'];
		$auto    = strtolower( trim( strtok( $headers['auto-submitted'][0] ?? 'no', ';' ) ) );
		return 'no' !== $auto
			|| isset( $headers['x-autoreply'] ) || isset( $headers['x-autorespond'] ) || isset( $headers['list-id'] ) || isset( $headers['list-unsubscribe'] )
			|| preg_match( '/^(bulk|junk|list|auto_reply)/i', $headers['precedence'][0] ?? '' )
			|| 0 === stripos( $headers['content-type'][0] ?? '', 'multipart/report' )
			|| '<>' === ( $headers['return-path'][0] ?? '' )
			|| preg_match( '/^(mailer-daemon|postmaster|no-?reply|do-?not-?reply)@/i', $mail['from_email'] )
			|| in_array( strtolower( $mail['from_email'] ), array( strtolower( self::address() ), strtolower( Settings::get()['from_email'] ) ), true );
	}

	/**
	 * Count something per sender.
	 *
	 * @param string $email  Sender.
	 * @param string $what   What is counted.
	 * @param int    $max    Limit.
	 * @param int    $period Seconds.
	 * @return bool False when the limit is reached.
	 */
	private static function within_limit( $email, $what, $max, $period ) {
		$key   = 'cdesk_rl_' . $what . '_' . md5( strtolower( $email ) );
		$count = (int) get_transient( $key );
		if ( $count >= $max ) {
			return false;
		}
		set_transient( $key, $count + 1, $period );
		return true;
	}

	/**
	 * Add an email to its ticket.
	 *
	 * @param object $ticket  Ticket row.
	 * @param array  $mail    Email.
	 * @param bool   $trusted False to let an agent approve it first.
	 * @return string|\WP_Error
	 */
	private static function add_reply( $ticket, $mail, $trusted ) {
		list( $text, $quoted ) = Mail_Parser::split_reply( $mail['text'] );
		// Only a quote. Better too much text than a lost reply.
		if ( '' === $text ) {
			$text   = $quoted;
			$quoted = '';
		}
		list( $files, $refused ) = Uploads::from_email( $mail['files'] );
		if ( '' === $text && ! $files && ! $refused ) {
			return 'ignored';
		}
		$own    = 0 === strcasecmp( $ticket->requester_email, $mail['from_email'] );
		$result = Tickets::reply(
			$ticket,
			$trusted ? 'customer' : 'held',
			Util::text_to_html( '' !== $text ? $text : __( 'The email has no text.', 'communitydesk' ) ),
			$files,
			'',
			array(
				'email_id'     => $mail['email_id'],
				'quoted'       => $quoted,
				'author_name'  => $own && $trusted ? $ticket->requester_name : $mail['from_name'],
				'author_email' => $mail['from_email'],
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::log_refused( $ticket->id, $refused );
		return $trusted ? 'reply' : 'held';
	}

	/**
	 * Open a ticket for an email that belongs to none.
	 *
	 * @param array $mail Email.
	 * @return string|\WP_Error
	 */
	private static function add_ticket( $mail ) {
		// Marking a ticket as spam also blocks its sender.
		if ( Tickets::in_spam( $mail['from_email'] ) ) {
			return 'ignored';
		}
		if ( ! self::config() || ! self::config()['new_tickets'] ) {
			$page = (int) Settings::get()['portal_page'];
			self::answer(
				$mail['from_email'],
				__( 'Please use our support page', 'communitydesk' ),
				__( '<p>Hi,</p><p>We do not read new messages at this address. Please <a href="{page_url}">open a ticket on our support page</a> and we will help you there.</p><p>{brand_name}</p>', 'communitydesk' ),
				$page ? get_permalink( $page ) : home_url( '/' )
			);
			return 'ignored';
		}
		list( $files, $refused ) = Uploads::from_email( $mail['files'] );
		$ticket                  = Tickets::create(
			array(
				'subject'     => '' !== $mail['subject'] ? $mail['subject'] : __( 'No subject', 'communitydesk' ),
				'name'        => $mail['from_name'],
				'email'       => $mail['from_email'],
				'message'     => Util::text_to_html( '' !== trim( $mail['text'] ) ? $mail['text'] : __( 'The email has no text.', 'communitydesk' ) ),
				'attachments' => $files,
				'source'      => 'email',
				'email_id'    => $mail['email_id'],
			)
		);
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		self::log_refused( $ticket->id, $refused );
		return 'ticket';
	}

	/**
	 * Tell the team which files were not saved.
	 *
	 * @param int      $ticket_id Ticket id.
	 * @param string[] $refused   Reasons.
	 */
	private static function log_refused( $ticket_id, $refused ) {
		if ( $refused ) {
			/* translators: %s: list of files and reasons */
			Tickets::log_event( $ticket_id, sprintf( __( 'Files in the email that were not saved: %s', 'communitydesk' ), esc_html( implode( ' ', $refused ) ) ), false );
		}
	}

	/**
	 * Answer a sender automatically, at most once a day.
	 *
	 * @param string $email   Sender.
	 * @param string $subject Subject.
	 * @param string $body    Body with {page_url}.
	 * @param string $url     Page.
	 */
	private static function answer( $email, $subject, $body, $url ) {
		if ( ! self::within_limit( $email, 'answer', 1, DAY_IN_SECONDS ) ) {
			return;
		}
		Emails::send(
			array( $email ),
			array(
				'key'     => 'email_answer',
				'subject' => $subject,
				'body'    => $body,
			),
			array(
				'{page_url}'   => $url,
				'{brand_name}' => Settings::get()['brand_name'],
			)
		);
	}
}
