<?php

namespace CommunityDesk\Tests;

use CommunityDesk\Rest_Public;
use CommunityDesk\Tickets;

/**
 * Public REST routes used by the support form and the customer portal.
 */
class PortalApiTest extends TestCase {

	private function form( $fields = array() ) {
		return $this->api(
			'POST',
			'/public/tickets',
			$fields + array(
				'email'   => 'visitor@example.com',
				'name'    => 'Vic Visitor',
				'subject' => 'Question',
				'message' => 'Hello there',
			)
		);
	}

	public function test_form_creates_a_ticket() {
		$data   = $this->form()->get_data();
		$ticket = Tickets::get_by_key( $data['key'] );
		$this->assertSame( 'visitor@example.com', $ticket->requester_email );
		$this->assertSame( 'portal', $ticket->source );
	}

	public function test_honeypot_pretends_to_work_without_creating_a_ticket() {
		$response = $this->form( array( 'cdesk_website' => 'https://spam.example' ) );
		$this->assertSame( array( 'ok' => true ), $response->get_data() );
		$this->assertSame( array(), communitydesk_get_tickets() );
	}

	public function test_form_is_rate_limited() {
		for ( $i = 0; $i < Rest_Public::MAX_PER_HOUR; $i++ ) {
			$this->assertSame( 200, $this->form()->get_status() );
		}
		$this->assertSame( 429, $this->form()->get_status() );
	}

	public function test_portal_routes_reject_a_wrong_token() {
		$ticket = $this->ticket();
		$before = Tickets::messages( $ticket->id );
		foreach ( array( 'reply', 'solve', 'rate', 'updates' ) as $action ) {
			$response = $this->api(
				'POST',
				"/public/tickets/{$ticket->ticket_key}/$action",
				array( 'token' => 'wrong', 'message' => 'Hi', 'rating' => 'good' )
			);
			$this->assertSame( 403, $response->get_status(), $action );
		}
		$this->assertSame( $before, Tickets::messages( $ticket->id ) );
	}

	public function test_customer_can_reply_solve_and_rate_with_the_token() {
		$ticket = $this->ticket();
		$path   = "/public/tickets/{$ticket->ticket_key}/";
		$token  = array( 'token' => $ticket->access_token );

		$this->assertSame( 200, $this->api( 'POST', $path . 'reply', $token + array( 'message' => 'More info' ) )->get_status() );
		$this->assertSame( 200, $this->api( 'POST', $path . 'solve', $token )->get_status() );
		$this->assertSame( 200, $this->api( 'POST', $path . 'rate', $token + array( 'rating' => 'good' ) )->get_status() );

		$ticket = Tickets::get( $ticket->id );
		$this->assertSame( 'solved', $ticket->status );
		$this->assertSame( 'good', $ticket->rating );
	}

	/**
	 * Fixed in 1.3.0. Rating again and again filled the ticket history.
	 *
	 * @group regression
	 */
	public function test_the_same_rating_is_logged_once() {
		$ticket = $this->ticket();
		foreach ( array( 1, 2, 3 ) as $i ) {
			$this->api( 'POST', "/public/tickets/{$ticket->ticket_key}/rate", array( 'token' => $ticket->access_token, 'rating' => 'good' ) );
		}
		$this->assertCount( 1, preg_grep( '/rated the support/', wp_list_pluck( Tickets::messages( $ticket->id ), 'body' ) ) );
	}

	/**
	 * Fixed in 1.3.0. An IPv6 connection has billions of addresses, each one got its own limit.
	 *
	 * @group regression
	 */
	public function test_rate_limit_treats_an_ipv6_network_as_one_visitor() {
		$old = $_SERVER['REMOTE_ADDR'] ?? '';
		$hash = function ( $ip ) {
			$_SERVER['REMOTE_ADDR'] = $ip;
			return \CommunityDesk\Util::visitor_hash();
		};
		$this->assertSame( $hash( '2001:db8:1:2::1' ), $hash( '2001:db8:1:2:aaaa::9' ) );
		$this->assertNotSame( $hash( '2001:db8:1:2::1' ), $hash( '2001:db8:1:3::1' ) );
		$this->assertNotSame( $hash( '10.0.0.1' ), $hash( '10.0.0.2' ) );
		$_SERVER['REMOTE_ADDR'] = $old;
	}

	public function test_find_my_tickets_does_not_reveal_whether_an_email_is_known() {
		$this->ticket();
		$known   = $this->api( 'POST', '/public/access', array( 'email' => 'customer@example.com' ) );
		$unknown = $this->api( 'POST', '/public/access', array( 'email' => 'nobody@example.com' ) );
		$this->assertSame( $known->get_status(), $unknown->get_status() );
		$this->assertSame( $known->get_data(), $unknown->get_data() );
	}
}
