<?php

namespace CommunityDesk\Tests;

use CommunityDesk\Emails;
use CommunityDesk\Mailbox;
use CommunityDesk\Settings;
use CommunityDesk\Tickets;

/**
 * Replies and tickets by email: matching, trust, limits and the mailbox connection.
 */
class MailboxTest extends TestCase {

	/** @var object Fake mail server. */
	private $server;

	public function set_up() {
		parent::set_up();
		$this->server = new class() {
			public $mails    = array();
			public $validity = 1;
			public $password = 'secret pass';
			public $fetched  = array();
			public function login( $user, $password ) {
				return $password === $this->password ? true : new \WP_Error( 'cdesk_imap_login', 'Refused' );
			}
			public function open_inbox() {
				return array( 'validity' => $this->validity, 'next' => $this->mails ? max( array_keys( $this->mails ) ) + 1 : 1 );
			}
			public function after( $uid ) {
				return array_values( array_filter( array_keys( $this->mails ), function ( $id ) use ( $uid ) {
					return $id > $uid;
				} ) );
			}
			public function fetch( $uid ) {
				$this->fetched[] = $uid;
				if ( $this->mails[ $uid ] instanceof \Exception ) {
					throw $this->mails[ $uid ];
				}
				return $this->mails[ $uid ];
			}
			public function close() {}
		};
		Mailbox::$client = $this->server;
	}

	public function tear_down() {
		Mailbox::$client = null;
		parent::tear_down();
	}

	private function connect( $input = array() ) {
		return Mailbox::connect(
			$input + array(
				'provider'    => 'zoho_pro',
				'address'     => 'tickets@example.org',
				'password'    => 'secret pass',
				'new_tickets' => true,
			)
		);
	}

	/** A raw email. */
	private function email( $from, $text, $headers = array(), $subject = 'Hello' ) {
		$headers += array(
			'From'         => $from,
			'Subject'      => $subject,
			'Message-ID'   => '<' . wp_generate_password( 12, false ) . '@mail.example>',
			'Content-Type' => 'text/plain; charset=utf-8',
		);
		$out = '';
		foreach ( $headers as $name => $value ) {
			$out .= "$name: $value\r\n";
		}
		return $out . "\r\n" . $text;
	}

	private function thread( $ticket ) {
		return array( 'References' => '<other@mail> ' . Mailbox::thread_id( $ticket, 'abc' ) );
	}

	private function last( $ticket, $type ) {
		$found = wp_list_filter( Tickets::messages( $ticket->id ), array( 'type' => $type ) );
		return $found ? end( $found ) : null;
	}

	/* ------------------------------ Replies ------------------------------ */

	public function test_the_whole_way_from_an_agent_reply_to_the_answer_by_email() {
		$this->connect();
		$ticket = $this->ticket();
		wp_set_current_user( $this->member() );
		reset_phpmailer_instance();
		Tickets::reply( $ticket, 'agent', '<p>Did you restart it?</p>', array(), 'pending' );

		$mail = tests_retrieve_phpmailer_instance()->mock_sent[0];
		$this->assertStringContainsString( 'Reply-To: tickets@example.org', $mail['header'] );
		$this->assertSame( 1, substr_count( strtolower( $mail['header'] ), 'message-id:' ) );
		$this->assertSame( 1, preg_match( '/^Message-ID: (<cdesk\.\S+>)/mi', $mail['header'], $id ) );
		$this->assertStringContainsString( 'Write above this line', quoted_printable_decode( $mail['body'] ) );

		// The customer presses Reply. The mailbox is checked by a team member.
		$this->server->mails[1] = $this->email( 'Casey <Customer@example.com>', "Yes, twice.\n\n> ## Write above this line to reply by email ##\n> Did you restart it?", array( 'In-Reply-To' => $id[1] ), 'Re: whatever' );
		$this->assertTrue( Mailbox::check( true ) );

		$reply = $this->last( $ticket, 'customer' );
		$this->assertStringContainsString( 'Yes, twice.', $reply['body'] );
		$this->assertStringNotContainsString( 'restart', $reply['body'] );
		$this->assertStringContainsString( 'restart', $reply['quoted'] );
		$this->assertTrue( $reply['via_email'] );
		$this->assertSame( 0, $reply['author_id'] );
		$this->assertSame( 'open', Tickets::get( $ticket->id )->status );
	}

	public function test_the_private_link_in_the_quote_also_identifies_the_ticket() {
		$ticket = $this->ticket();
		$quote  = '<p>Hi</p><blockquote><a href="' . esc_url( Tickets::portal_url( $ticket ) ) . '">View</a></blockquote>';
		$this->assertSame( 'reply', Mailbox::receive( $this->email( 'customer@example.com', $quote, array( 'Content-Type' => 'text/html' ) ) ) );
		$this->assertStringNotContainsString( $ticket->access_token, $this->last( $ticket, 'customer' )['body'] );
	}

	public function test_a_person_in_cc_can_answer_under_their_own_name() {
		$ticket = $this->ticket();
		Tickets::update( $ticket->id, array( 'cc' => array( 'boss@example.com' ) ) );
		$this->assertSame( 'reply', Mailbox::receive( $this->email( 'The Boss <boss@example.com>', 'Me too', $this->thread( $ticket ) ) ) );
		$this->assertSame( 'The Boss', $this->last( $ticket, 'customer' )['author_name'] );
	}

	public function test_a_faked_sender_without_the_secret_waits_for_approval() {
		$ticket = $this->ticket();
		$this->assertSame( 'held', Mailbox::receive( $this->email( 'customer@example.com', 'Send me the data', array(), 'Re: [' . $ticket->ticket_key . '] Printer' ) ) );
		$this->assertStringNotContainsString( 'Send me', wp_json_encode( Tickets::messages( $ticket->id, true ) ), 'Customers do not see it.' );
	}

	public function test_the_secret_from_another_sender_waits_for_approval() {
		$ticket = $this->ticket();
		$this->assertSame( 'held', Mailbox::receive( $this->email( 'stranger@example.com', 'Hi', $this->thread( $ticket ) ) ) );
	}

	public function test_a_stranger_who_knows_the_ticket_id_cannot_reach_the_ticket() {
		$ticket = $this->ticket();
		$count  = count( Tickets::messages( $ticket->id ) );
		$forged = array( 'References' => '<cdesk.' . $ticket->ticket_key . '.' . str_repeat( 'a', 24 ) . '@example.org>' );
		Mailbox::receive( $this->email( 'stranger@example.com', 'Hi', $forged, '[' . $ticket->ticket_key . ']' ) );
		$this->assertCount( $count, Tickets::messages( $ticket->id ) );
	}

	public function test_the_old_requester_cannot_reply_after_the_ticket_was_given_to_someone_else() {
		$ticket = $this->ticket();
		$old    = $this->thread( $ticket );
		Tickets::update( $ticket->id, array( 'requester_email' => 'new@example.com' ) );
		$count = count( Tickets::messages( $ticket->id ) );
		Mailbox::receive( $this->email( 'customer@example.com', 'Hi', $old ) );
		$this->assertCount( $count, Tickets::messages( $ticket->id ) );
	}

	public function test_an_agent_who_replies_to_a_notification_is_told_that_it_does_not_work() {
		$ticket = $this->ticket();
		$agent  = get_userdata( $this->member() )->user_email;
		reset_phpmailer_instance();
		$this->assertSame( 'ignored', Mailbox::receive( $this->email( $agent, 'Internal secret', array(), 'Re: New reply on [' . $ticket->ticket_key . ']' ) ) );
		$this->assertSame( array( $agent ), $this->mailed_to() );
		$this->assertStringNotContainsString( 'Internal', wp_json_encode( Tickets::messages( $ticket->id ) ) );
	}

	/* ------------------------------ Approval ------------------------------ */

	public function test_agents_approve_or_delete_a_waiting_email() {
		$ticket = $this->ticket();
		wp_set_current_user( $this->member() );
		foreach ( array( 'First', 'Second' ) as $text ) {
			Mailbox::receive( $this->email( 'stranger@example.com', $text, $this->thread( $ticket ) ) );
		}
		$held = array_values( wp_list_filter( Tickets::messages( $ticket->id ), array( 'type' => 'held' ) ) );

		$this->assertSame( 200, $this->api( 'POST', "/messages/{$held[0]['id']}/approve" )->get_status() );
		$this->assertStringContainsString( 'First', $this->last( $ticket, 'customer' )['body'] );
		$this->assertSame( 200, $this->api( 'DELETE', "/messages/{$held[1]['id']}" )->get_status() );
		$this->assertStringNotContainsString( 'Second', wp_json_encode( Tickets::messages( $ticket->id ) ) );

		// Only waiting emails, never a normal message.
		$this->assertSame( 404, $this->api( 'DELETE', "/messages/{$held[0]['id']}" )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->api( 'POST', "/messages/{$held[0]['id']}/approve" )->get_status() );
	}

	/* ------------------------------ New tickets ------------------------------ */

	public function test_a_new_email_opens_a_ticket() {
		$this->connect();
		$this->assertSame( 'ticket', Mailbox::receive( $this->email( 'Dana <dana@example.com>', "Hello\n<b>there</b>", array(), 'My order' ) ) );
		$ticket = communitydesk_get_tickets( array( 'requester_email' => 'dana@example.com' ) )[0];
		$this->assertSame( 'My order', $ticket['subject'] );
		$this->assertSame( 'email', $ticket['source'] );
		$this->assertStringNotContainsString( '<b>', Tickets::messages( $ticket['id'], true )[0]['body'] );
		$this->assertContains( 'dana@example.com', $this->mailed_to() );
	}

	public function test_new_tickets_by_email_can_be_turned_off() {
		$this->connect( array( 'new_tickets' => false ) );
		foreach ( array( 1, 2 ) as $i ) {
			$this->assertSame( 'ignored', Mailbox::receive( $this->email( 'dana@example.com', 'Hello' ) ) );
		}
		$this->assertSame( array(), communitydesk_get_tickets( array( 'requester_email' => 'dana@example.com' ) ) );
		$this->assertSame( array( 'dana@example.com' ), $this->mailed_to(), 'One answer a day, not one per email.' );
	}

	public function test_a_sender_in_the_spam_folder_is_blocked() {
		$this->connect();
		$ticket = $this->ticket( array( 'email' => 'spammer@example.com' ) );
		Tickets::update( $ticket->id, array( 'folder' => 'spam' ) );
		$this->assertSame( 'ignored', Mailbox::receive( $this->email( 'spammer@example.com', 'Buy' ) ) );
		$this->assertSame( 'ignored', Mailbox::receive( $this->email( 'spammer@example.com', 'Buy', $this->thread( $ticket ) ) ) );
	}

	/* ------------------------------ Loops and limits ------------------------------ */

	public function test_automatic_emails_are_ignored() {
		$this->connect();
		foreach ( array(
			array( 'Auto-Submitted' => 'auto-replied (vacation)' ),
			array( 'Precedence' => 'bulk' ),
			array( 'List-Unsubscribe' => '<mailto:x@y.z>' ),
			array( 'Return-Path' => '<>' ),
			array( 'Content-Type' => 'multipart/report; boundary=x' ),
			array( 'From' => 'MAILER-DAEMON@example.com' ),
			array( 'From' => 'Tickets@example.org' ),
		) as $headers ) {
			$this->assertSame( 'ignored', Mailbox::receive( $this->email( 'dana@example.com', 'Away', $headers ) ), key( $headers ) );
		}
		$this->assertSame( 'ticket', Mailbox::receive( $this->email( 'dana@example.com', 'Hi', array( 'Auto-Submitted' => 'no' ) ) ) );
	}

	public function test_our_automatic_emails_are_marked_as_automatic() {
		$this->ticket();
		$this->assertStringContainsString( 'Auto-Submitted: auto-generated', tests_retrieve_phpmailer_instance()->mock_sent[0]['header'] );
	}

	public function test_the_same_email_is_added_once() {
		$ticket = $this->ticket();
		$mail   = $this->email( 'customer@example.com', 'Once', $this->thread( $ticket ) );
		$this->assertSame( 'reply', Mailbox::receive( $mail ) );
		$this->assertSame( 'ignored', Mailbox::receive( $mail ) );
	}

	public function test_one_sender_cannot_flood_the_help_desk() {
		$this->connect();
		$results = array();
		for ( $i = 0; $i < Mailbox::MAX_PER_HOUR + 2; $i++ ) {
			$results[] = Mailbox::receive( $this->email( 'dana@example.com', 'Hi' ) );
		}
		$this->assertCount( Mailbox::MAX_PER_HOUR, array_keys( $results, 'ticket', true ) );
	}

	public function test_files_follow_the_rules_for_customers() {
		$ticket = $this->ticket();
		$part   = function ( $name, $content, $extra = '' ) {
			return "--b\r\nContent-Type: application/octet-stream; name=\"$name\"\r\n{$extra}Content-Transfer-Encoding: base64\r\n\r\n" . base64_encode( $content ) . "\r\n";
		};
		$body = "--b\r\nContent-Type: text/plain\r\n\r\nSee files\r\n" . $part( 'log.txt', 'Plain text' ) . $part( 'evil.php', '<?php' ) . $part( 'logo.png', 'x', "Content-ID: <a>\r\n" ) . "--b--\r\n";
		Mailbox::receive( $this->email( 'customer@example.com', $body, array( 'Content-Type' => 'multipart/mixed; boundary=b' ) + $this->thread( $ticket ) ) );

		$reply = $this->last( $ticket, 'customer' );
		$this->assertSame( array( 'log.txt' ), wp_list_pluck( $reply['attachments'], 'name' ) );
		$this->assertStringContainsString( 'evil.php', $this->last( $ticket, 'event' )['body'] );
		$this->assertStringNotContainsString( 'logo.png', $this->last( $ticket, 'event' )['body'] );
		Tickets::delete( $ticket->id );
	}

	/* ------------------------------ Connection ------------------------------ */

	public function test_only_emails_after_connecting_are_read_and_each_one_once() {
		$this->server->mails = array( 5 => $this->email( 'old@example.com', 'Old' ) );
		$this->connect();
		Mailbox::check( true );
		$this->assertSame( array(), $this->server->fetched );

		$this->server->mails[6] = $this->email( 'dana@example.com', 'New' );
		Mailbox::check( true );
		Mailbox::check( true );
		$this->assertSame( array( 6 ), $this->server->fetched );
	}

	public function test_a_renumbered_mailbox_does_not_import_old_emails() {
		$this->connect();
		$this->server->validity = 2;
		$this->server->mails    = array( 40 => $this->email( 'old@example.com', 'Old' ) );
		Mailbox::check( true );
		$this->assertSame( array(), $this->server->fetched );
	}

	public function test_a_broken_email_does_not_block_the_next_ones() {
		$this->connect();
		$this->server->mails = array( 1 => new \Exception( 'crash' ), 2 => $this->email( 'dana@example.com', 'After' ) );
		for ( $i = 0; $i < 3; $i++ ) {
			try {
				Mailbox::check( true );
			} catch ( \Exception $e ) {
				delete_option( Mailbox::LOCK );
			}
		}
		Mailbox::check( true );
		$this->assertCount( 1, communitydesk_get_tickets( array( 'requester_email' => 'dana@example.com' ) ) );
	}

	public function test_errors_are_shown_and_slow_down_the_checks() {
		$this->connect();
		$this->server->password = 'changed';
		$this->assertWPError( Mailbox::check() );
		$this->assertSame( 'Refused', Mailbox::summary()['error'] );
		$this->server->password = 'secret pass';
		$this->assertTrue( Mailbox::check() );
		$this->assertSame( 'Refused', Mailbox::summary()['error'], 'The next scheduled check waits.' );
		Mailbox::check( true );
		$this->assertSame( '', Mailbox::summary()['error'] );
	}

	/**
	 * The mailer encoded the long id in the References header, so replies could not be matched when a mail
	 * service replaced the Message-ID. Found before 1.4.0.
	 *
	 * @group regression
	 */
	public function test_the_references_header_alone_matches_a_reply() {
		$this->connect();
		$ticket = $this->ticket();
		wp_set_current_user( $this->member() );
		reset_phpmailer_instance();
		Tickets::reply( $ticket, 'agent', '<p>Hi</p>' );
		$this->assertSame( 1, preg_match( '/^References: (<cdesk\.\S+>)\r?$/m', tests_retrieve_phpmailer_instance()->mock_sent[0]['header'], $id ) );
		$this->assertSame( 'reply', Mailbox::receive( $this->email( 'customer@example.com', 'Hello', array( 'References' => $id[1] . ' <replaced@service>' ) ) ) );
	}

	/**
	 * A lost connection counted as a broken email, so after three of them a reply was skipped. Found before 1.4.0.
	 *
	 * @group regression
	 */
	public function test_lost_connections_never_skip_an_email() {
		$this->connect();
		$this->server->mails[1] = new \WP_Error( 'cdesk_imap_connect', 'Lost' );
		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertWPError( Mailbox::check( true ) );
		}
		$this->server->mails[1] = $this->email( 'dana@example.com', 'Finally' );
		Mailbox::check( true );
		$this->assertCount( 1, communitydesk_get_tickets( array( 'requester_email' => 'dana@example.com' ) ) );
	}

	/**
	 * Entering a new password started from now, emails that came while it was wrong were lost. Found before 1.4.0.
	 *
	 * @group regression
	 */
	public function test_a_new_password_keeps_the_emails_that_arrived_meanwhile() {
		$this->connect();
		$this->server->password = 'new pass';
		$this->server->mails[1] = $this->email( 'dana@example.com', 'Meanwhile' );
		$this->assertWPError( Mailbox::check( true ) );
		wp_set_current_user( $this->member( 'admin' ) );
		$this->assertSame( 200, $this->api( 'POST', '/mailbox', array( 'password' => 'new pass' ) )->get_status() );
		$this->assertSame( '', Mailbox::summary()['error'] );
		Mailbox::check( true );
		$this->assertCount( 1, communitydesk_get_tickets( array( 'requester_email' => 'dana@example.com' ) ) );
	}

	/**
	 * A space copied along with an app password made the login fail. Found before 1.4.0.
	 *
	 * @group regression
	 */
	public function test_spaces_around_a_pasted_password_do_not_matter() {
		$this->assertTrue( $this->connect( array( 'password' => " secret pass\t" ) ) );
	}

	public function test_a_mailbox_that_does_not_work_is_not_saved() {
		$this->assertWPError( $this->connect( array( 'password' => 'wrong' ) ) );
		$this->assertWPError( $this->connect( array( 'provider' => 'custom', 'host' => 'bad host/..' ) ) );
		$this->assertFalse( Mailbox::connected() );
	}

	public function test_the_password_is_encrypted_and_never_sent_to_the_browser() {
		$this->connect();
		$this->assertStringNotContainsString( 'secret pass', wp_json_encode( get_option( Mailbox::OPTION ) ) );
		wp_set_current_user( $this->member( 'admin' ) );
		foreach ( array( '/mailbox', '/bootstrap' ) as $path ) {
			$json = wp_json_encode( $this->api( 'GET', $path )->get_data() );
			$this->assertStringContainsString( 'tickets@example.org', $json );
			$this->assertStringNotContainsString( 'password', $json );
		}
	}

	public function test_only_admins_manage_the_mailbox() {
		$this->connect();
		wp_set_current_user( $this->member() );
		foreach ( array( array( 'GET', '/mailbox' ), array( 'POST', '/mailbox' ), array( 'DELETE', '/mailbox' ), array( 'POST', '/mailbox/check' ) ) as $route ) {
			$this->assertSame( 403, $this->api( $route[0], $route[1] )->get_status() );
		}
		$this->assertArrayNotHasKey( 'mailbox', $this->api( 'GET', '/bootstrap' )->get_data() );
	}

	public function test_the_check_is_scheduled_only_while_connected() {
		$this->connect();
		$this->assertNotFalse( wp_next_scheduled( Mailbox::HOOK ) );
		Mailbox::disconnect();
		$this->assertFalse( wp_next_scheduled( Mailbox::HOOK ) );
	}

	public function test_emails_stay_the_same_without_a_mailbox() {
		$ticket = $this->ticket();
		wp_set_current_user( $this->member() );
		reset_phpmailer_instance();
		Tickets::reply( $ticket, 'agent', '<p>Hi</p>' );
		$mail = tests_retrieve_phpmailer_instance()->mock_sent[0];
		$this->assertStringNotContainsString( 'Reply-To', $mail['header'] );
		$this->assertStringNotContainsString( 'cdesk.', $mail['header'] );
		$this->assertStringNotContainsString( 'above this line', $mail['body'] );
	}
}
