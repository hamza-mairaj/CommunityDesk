<?php

namespace CommunityDesk\Tests;

use CommunityDesk\Imap;

/**
 * The IMAP conversation, with a server whose answers are written in advance.
 */
class ImapTest extends TestCase {

	/** @var resource */
	private $server;

	private function client( $answers ) {
		list( $client, $this->server ) = stream_socket_pair( STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0 );
		fwrite( $this->server, $answers );
		stream_socket_shutdown( $this->server, STREAM_SHUT_WR );
		return new Imap( $client );
	}

	private function sent() {
		stream_set_blocking( $this->server, false );
		return stream_get_contents( $this->server );
	}

	public function test_reads_new_messages_without_changing_the_mailbox() {
		$mail = "Subject: Hi\r\n\r\na2 OK this line is part of the email\r\n";
		$imap = $this->client(
			"* CAPABILITY IMAP4rev1\r\na1 OK done\r\n"
			. "* 3 EXISTS\r\n* OK [UIDVALIDITY 77] ok\r\n* OK [UIDNEXT 12] ok\r\na2 OK [READ-ONLY] done\r\n"
			. "* SEARCH 11 9\r\na3 OK done\r\n"
			. "* 3 FETCH (UID 11 RFC822.SIZE " . strlen( $mail ) . ")\r\na4 OK done\r\n"
			. '* 3 FETCH (UID 11 BODY[] {' . strlen( $mail ) . "}\r\n" . $mail . ")\r\na5 OK done\r\n"
		);
		$this->assertTrue( $imap->login( 'me@example.com', 'pa"ss\\word' ) );
		$this->assertSame( array( 'validity' => 77, 'next' => 12 ), $imap->open_inbox() );
		$this->assertSame( array( 11 ), $imap->after( 9 ), 'Older numbers are left out.' );
		$this->assertSame( $mail, $imap->fetch( 11 ) );

		$sent = $this->sent();
		$this->assertStringContainsString( 'a1 LOGIN "me@example.com" "pa\"ss\\\\word"', $sent );
		$this->assertStringContainsString( 'EXAMINE "INBOX"', $sent );
		$this->assertStringContainsString( 'BODY.PEEK[]', $sent );
		$this->assertDoesNotMatchRegularExpression( '/SELECT|STORE|EXPUNGE|BODY\[/', $sent );
	}

	public function test_wrong_password() {
		$result = $this->client( "a1 NO [AUTHENTICATIONFAILED] Invalid credentials\r\n" )->login( 'me', 'x' );
		$this->assertSame( 'cdesk_imap_login', $result->get_error_code() );
		$this->assertStringContainsString( 'Invalid credentials', $result->get_error_message() );
	}

	public function test_a_password_cannot_add_commands() {
		$imap = $this->client( "a1 OK\r\n" );
		$this->assertWPError( $imap->login( 'me', "x\"\r\na2 DELETE INBOX" ) );
		$this->assertSame( '', $this->sent() );
	}

	public function test_too_large_messages_are_not_downloaded() {
		$imap = $this->client( "* 1 FETCH (UID 5 RFC822.SIZE 99999999)\r\na1 OK\r\n" );
		$this->assertSame( '', $imap->fetch( 5 ) );
		$this->assertStringNotContainsString( 'BODY', $this->sent() );
	}

	public function test_a_lost_connection_is_an_error() {
		$this->assertWPError( $this->client( "* 1 FETCH (UID 5 RFC822.SIZE 50)\r\na1 OK\r\n* 1 FETCH (BODY[] {50}\r\nhalf" )->fetch( 5 ) );
		$this->assertWPError( $this->client( '' )->open_inbox() );
	}
}
