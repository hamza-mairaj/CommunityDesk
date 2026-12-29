<?php

namespace CommunityDesk\Tests;

use CommunityDesk\Tickets;

/**
 * Who can read a ticket on the customer portal.
 */
class PortalAccessTest extends TestCase {

	/** Log in as a new subscriber. */
	private function customer( $email = 'someone@example.com' ) {
		$user = self::factory()->user->create_and_get( array( 'user_email' => $email, 'role' => 'subscriber' ) );
		wp_set_current_user( $user->ID );
		return $user;
	}

	/** Collect the HTML of every email sent from now on. */
	private function record_mail( &$html ) {
		$html = '';
		add_filter(
			'wp_mail',
			function ( $mail ) use ( &$html ) {
				$html .= $mail['message'];
				return $mail;
			}
		);
	}

	private function portal( $args = array() ) {
		$_GET = $args;
		$html = do_shortcode( '[communitydesk]' );
		$_GET = array();
		return $html;
	}

	/**
	 * Fixed in 1.3.0. The form returned the private link, so someone could open a ticket with
	 * another person's email and read what the team answered.
	 *
	 * @group regression
	 */
	public function test_the_private_link_only_goes_to_the_mailbox() {
		$this->record_mail( $html );
		$data   = $this->api( 'POST', '/public/tickets', array( 'email' => 'victim@example.com', 'subject' => 'Hi', 'message' => 'Hello' ) )->get_data();
		$ticket = Tickets::get_by_key( $data['key'] );
		$this->assertStringNotContainsString( $ticket->access_token, wp_json_encode( $data ) );

		$this->assertStringContainsString( $ticket->access_token, $html );
	}

	/**
	 * Fixed in 1.3.0. The link of the old requester kept working after a ticket was given to
	 * someone else, for example after a typo in the email was corrected.
	 *
	 * @group regression
	 */
	public function test_the_old_link_stops_working_when_the_requester_changes() {
		$ticket = $this->ticket();
		$old    = $ticket->access_token;
		Tickets::update( $ticket->id, array( 'requester_email' => 'customer@example.com', 'subject' => 'New subject' ) );
		$this->assertTrue( Tickets::check_token( Tickets::get( $ticket->id ), $old ), 'Other changes keep the link.' );

		Tickets::update( $ticket->id, array( 'requester_email' => 'other@example.com' ) );
		$new = Tickets::get( $ticket->id );
		$this->assertFalse( Tickets::check_token( $new, $old ) );
		$this->assertSame( 40, strlen( $new->access_token ) );
	}

	public function test_the_private_link_opens_the_ticket_without_an_account() {
		$ticket = $this->ticket( array( 'message' => 'Secret text' ) );
		$this->assertStringContainsString( 'Secret text', $this->portal( array( 'cdesk_ticket' => $ticket->ticket_key, 'cdesk_token' => $ticket->access_token ) ) );
		$this->assertStringNotContainsString( 'Secret text', $this->portal( array( 'cdesk_ticket' => $ticket->ticket_key, 'cdesk_token' => 'wrong' ) ) );
	}

	/** The plugin trusts the email address of the account. Verifying it is up to the site. */
	public function test_a_logged_in_customer_sees_only_their_own_tickets() {
		$mine   = $this->ticket( array( 'subject' => 'My printer', 'message' => 'It is on fire' ) );
		$others = $this->ticket( array( 'email' => 'other@example.com', 'subject' => 'Not yours' ) );
		$this->customer( 'Customer@example.com' );

		$html = $this->portal( array( 'cdesk_status' => 'all' ) );
		$this->assertStringContainsString( 'My printer', $html );
		$this->assertStringNotContainsString( 'Not yours', $html );
		$this->assertStringContainsString( 'It is on fire', $this->portal( array( 'cdesk_ticket' => $mine->ticket_key ) ) );
		$this->assertStringNotContainsString( 'Not yours', $this->portal( array( 'cdesk_ticket' => $others->ticket_key ) ) );
	}
}
