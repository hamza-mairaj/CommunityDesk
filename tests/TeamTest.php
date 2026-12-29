<?php

namespace CommunityDesk\Tests;

use CommunityDesk\Frontend;
use CommunityDesk\Team;
use CommunityDesk\Tickets;

/**
 * Team members and their own profile.
 */
class TeamTest extends TestCase {

	/** Log in as an agent whose WordPress name is Real Name. */
	private function agent() {
		$id = $this->member();
		wp_update_user( array( 'ID' => $id, 'display_name' => 'Real Name' ) );
		wp_set_current_user( $id );
		return $id;
	}

	private function thread( $ticket ) {
		return ( new Frontend() )->thread_html( Tickets::get( $ticket->id ) );
	}

	private function last_email() {
		$sent = tests_retrieve_phpmailer_instance()->mock_sent;
		return quoted_printable_decode( end( $sent )['body'] );
	}

	public function test_customers_see_the_wordpress_name_by_default() {
		$ticket = $this->ticket();
		$this->agent();
		Tickets::reply( $ticket, 'agent', '<p>Hello</p>' );
		$this->assertStringContainsString( 'Real Name', $this->thread( $ticket ) );
	}

	public function test_customer_name_replaces_the_real_name_on_the_portal_and_in_emails() {
		$ticket = $this->ticket();
		$agent  = $this->agent();
		update_option(
			'cdesk_email_templates',
			array( 'agent_reply' => array( 'enabled' => true, 'subject' => 'Re', 'body' => '<p>{author_name} for {agent_name}</p>' ) )
		);
		Tickets::update( $ticket->id, array( 'agent_id' => $agent ) );
		Tickets::reply( $ticket, 'agent', '<p>Before the change</p>' );

		$data = $this->api( 'POST', '/me', array( 'public_name' => 'Sam <b>from Support</b>' ) )->get_data();
		$this->assertSame( 'Sam from Support', $data['public_name'] );
		Tickets::reply( Tickets::get( $ticket->id ), 'agent', '<p>After the change</p>' );

		// Earlier replies change too.
		$this->assertSame( 2, substr_count( $this->thread( $ticket ), 'Sam from Support' ) );
		$this->assertStringNotContainsString( 'Real Name', $this->thread( $ticket ) );
		$this->assertStringContainsString( 'Sam from Support for Sam from Support', $this->last_email() );
	}

	public function test_the_team_still_sees_the_real_name() {
		$ticket = $this->ticket();
		$agent  = $this->agent();
		Team::set_public_name( $agent, 'Sam' );
		Tickets::reply( $ticket, 'agent', '<p>Hello</p>' );

		$messages = Tickets::messages( $ticket->id, true );
		$this->assertSame( 'Real Name', end( $messages )['author_name'] );
		$this->assertSame( 'Real Name', get_userdata( $agent )->display_name );
	}

	public function test_real_name_stays_hidden_after_the_member_leaves() {
		$ticket = $this->ticket();
		$agent  = $this->agent();
		Team::set_public_name( $agent, 'Sam' );
		Tickets::reply( $ticket, 'agent', '<p>Hello</p>' );
		Team::remove_member( $agent );
		$this->assertStringNotContainsString( 'Real Name', $this->thread( $ticket ) );
	}

	public function test_saving_one_profile_field_keeps_the_other_and_empty_removes_it() {
		$this->agent();
		$this->api( 'POST', '/me', array( 'public_name' => 'Sam', 'signature' => 'Bye' ) );
		$this->api( 'POST', '/me', array( 'signature' => 'See you' ) );
		$this->assertSame( 'Sam', $this->api( 'GET', '/me' )->get_data()['public_name'] );

		$this->api( 'POST', '/me', array( 'public_name' => ' ' ) );
		$data = $this->api( 'GET', '/me' )->get_data();
		$this->assertSame( '', $data['public_name'] );
		$this->assertStringContainsString( 'See you', $data['signature'] );
	}
}
