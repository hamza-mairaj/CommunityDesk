<?php
/**
 * Small IMAP client.
 *
 * PHP no longer ships its IMAP extension, and the help desk only needs to read new messages.
 * The mailbox is opened read only, so nothing in it is ever changed.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- A network connection, not the file system.

/**
 * Reads the inbox of a mailbox over an encrypted connection.
 */
class Imap {

	const PORT    = 993;
	const TIMEOUT = 15;

	// Largest message that is downloaded.
	const MAX_BYTES = 26214400;

	/**
	 * Connection.
	 *
	 * @var resource
	 */
	private $stream;

	/**
	 * Number of the last command.
	 *
	 * @var int
	 */
	private $tag = 0;

	/**
	 * Use an open connection.
	 *
	 * @param resource $stream Connection.
	 */
	public function __construct( $stream ) {
		$this->stream = $stream;
		stream_set_timeout( $stream, self::TIMEOUT );
	}

	/**
	 * Connect to a server. The certificate must be valid for the host.
	 *
	 * @param string $host Server.
	 * @return Imap|\WP_Error
	 */
	public static function connect( $host ) {
		$context = stream_context_create(
			array(
				'ssl' => array(
					'verify_peer'      => true,
					'verify_peer_name' => true,
					'peer_name'        => $host,
					'cafile'           => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
				),
			)
		);
		$stream  = @stream_socket_client( 'ssl://' . $host . ':' . self::PORT, $code, $message, self::TIMEOUT, STREAM_CLIENT_CONNECT, $context ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Reported below.
		if ( ! $stream ) {
			/* translators: %s: server name */
			return new \WP_Error( 'cdesk_imap_connect', sprintf( __( 'Could not connect to %s. Check the server name. Some web hosts block connections to mail servers on port 993.', 'communitydesk' ), $host ) );
		}
		$imap     = new self( $stream );
		$greeting = $imap->line();
		if ( is_wp_error( $greeting ) || 0 !== strpos( $greeting, '* OK' ) ) {
			return self::broken();
		}
		return $imap;
	}

	/**
	 * Sign in.
	 *
	 * @param string $user     User name.
	 * @param string $password Password.
	 * @return true|\WP_Error
	 */
	public function login( $user, $password ) {
		// A line break would start another command.
		if ( preg_match( '/[\r\n\0]/', $user . $password ) ) {
			return new \WP_Error( 'cdesk_imap_login', __( 'The user name or password is not valid.', 'communitydesk' ) );
		}
		$result = $this->command( 'LOGIN "' . addcslashes( $user, '"\\' ) . '" "' . addcslashes( $password, '"\\' ) . '"' );
		if ( is_wp_error( $result ) && 'cdesk_imap_refused' === $result->get_error_code() ) {
			/* translators: %s: answer of the mail server */
			return new \WP_Error( 'cdesk_imap_login', sprintf( __( 'The mail server refused the login: %s', 'communitydesk' ), $result->get_error_message() ) );
		}
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Open the inbox, read only.
	 *
	 * @return array|\WP_Error validity, which changes when the server renumbers messages, and next, the number of the next message.
	 */
	public function open_inbox() {
		$lines = $this->command( 'EXAMINE "INBOX"' );
		if ( is_wp_error( $lines ) ) {
			return $lines;
		}
		$text = implode( "\n", wp_list_pluck( $lines, 'text' ) );
		$box  = array(
			'validity' => preg_match( '/\[UIDVALIDITY (\d+)/i', $text, $m ) ? (int) $m[1] : 0,
			'next'     => preg_match( '/\[UIDNEXT (\d+)/i', $text, $m ) ? (int) $m[1] : 0,
		);
		if ( ! $box['next'] ) {
			$uids = $this->search( 'ALL' );
			if ( is_wp_error( $uids ) ) {
				return $uids;
			}
			$box['next'] = $uids ? max( $uids ) + 1 : 1;
		}
		return $box;
	}

	/**
	 * Numbers of the messages after a message, oldest first.
	 *
	 * @param int $uid Last message already handled.
	 * @return int[]|\WP_Error
	 */
	public function after( $uid ) {
		$uids = $this->search( 'UID ' . ( (int) $uid + 1 ) . ':*' );
		if ( is_wp_error( $uids ) ) {
			return $uids;
		}
		// A range that ends in * always contains the newest message, also when it is older.
		$uids = array_filter(
			$uids,
			function ( $found ) use ( $uid ) {
				return $found > (int) $uid;
			}
		);
		sort( $uids );
		return $uids;
	}

	/**
	 * Download a message without marking it as read.
	 *
	 * @param int $uid Message number.
	 * @return string|\WP_Error Empty when the message is gone or too large.
	 */
	public function fetch( $uid ) {
		$lines = $this->command( 'UID FETCH ' . (int) $uid . ' (RFC822.SIZE)' );
		if ( is_wp_error( $lines ) ) {
			return $lines;
		}
		$size = preg_match( '/RFC822\.SIZE (\d+)/i', implode( "\n", wp_list_pluck( $lines, 'text' ) ), $m ) ? (int) $m[1] : 0;
		if ( ! $size || $size > self::MAX_BYTES ) {
			return '';
		}
		$lines = $this->command( 'UID FETCH ' . (int) $uid . ' (BODY.PEEK[])' );
		if ( is_wp_error( $lines ) ) {
			return $lines;
		}
		foreach ( $lines as $line ) {
			if ( $line['data'] ) {
				return $line['data'][0];
			}
		}
		return '';
	}

	/**
	 * Close the connection.
	 */
	public function close() {
		if ( is_resource( $this->stream ) ) {
			$this->command( 'LOGOUT' );
			fclose( $this->stream );
		}
	}

	/**
	 * Search messages.
	 *
	 * @param string $what Search criteria.
	 * @return int[]|\WP_Error
	 */
	private function search( $what ) {
		$lines = $this->command( 'UID SEARCH ' . $what );
		if ( is_wp_error( $lines ) ) {
			return $lines;
		}
		$uids = array();
		foreach ( $lines as $line ) {
			if ( preg_match( '/^\* SEARCH([\d ]*)/i', $line['text'], $m ) ) {
				$uids = array_merge( $uids, array_map( 'intval', preg_split( '/ +/', $m[1], -1, PREG_SPLIT_NO_EMPTY ) ) );
			}
		}
		return $uids;
	}

	/**
	 * Send a command and read its answer.
	 *
	 * @param string $command Command.
	 * @return array|\WP_Error Lines, each with text and data, the raw blocks sent inside the line.
	 */
	private function command( $command ) {
		$tag  = 'a' . ( ++$this->tag );
		$send = $tag . ' ' . $command . "\r\n";
		if ( strlen( $send ) !== @fwrite( $this->stream, $send ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return self::broken();
		}
		$lines = array();
		while ( true ) {
			$text = $this->line();
			if ( is_wp_error( $text ) ) {
				return $text;
			}
			$data = array();
			// {123} at the end of a line announces a block of 123 bytes, then the line goes on.
			while ( preg_match( '/\{(\d+)\}$/', $text, $m ) ) {
				$size  = (int) $m[1];
				$block = $size <= self::MAX_BYTES ? stream_get_contents( $this->stream, $size ) : false;
				$rest  = $this->line();
				if ( false === $block || strlen( $block ) !== $size || is_wp_error( $rest ) ) {
					return self::broken();
				}
				$data[] = $block;
				$text   = substr( $text, 0, -strlen( $m[0] ) ) . $rest;
			}
			if ( 0 === strpos( $text, $tag . ' ' ) ) {
				$answer = substr( $text, strlen( $tag ) + 1 );
				return 0 === stripos( $answer, 'OK' ) ? $lines : new \WP_Error( 'cdesk_imap_refused', sanitize_text_field( mb_substr( $answer, 0, 200 ) ) );
			}
			$lines[] = array(
				'text' => $text,
				'data' => $data,
			);
		}
	}

	/**
	 * Read one line.
	 *
	 * @return string|\WP_Error
	 */
	private function line() {
		$line = fgets( $this->stream );
		return false === $line ? self::broken() : rtrim( $line, "\r\n" );
	}

	/**
	 * The connection ended or timed out.
	 *
	 * @return \WP_Error
	 */
	private static function broken() {
		return new \WP_Error( 'cdesk_imap_connect', __( 'The mail server stopped answering. The next check tries again.', 'communitydesk' ) );
	}
}
