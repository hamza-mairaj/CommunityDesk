<?php

namespace CommunityDesk\Tests;

use CommunityDesk\Tickets;

/**
 * Admin REST routes: who may call them and what they change.
 */
class AdminApiTest extends TestCase {

	public function test_ticket_routes_need_an_agent() {
		$this->assertSame( 401, $this->api( 'GET', '/tickets' )->get_status() );

		wp_set_current_user( self::factory()->user->create() );
		$this->assertSame( 403, $this->api( 'GET', '/tickets' )->get_status() );

		wp_set_current_user( $this->member() );
		$this->assertSame( 200, $this->api( 'GET', '/tickets' )->get_status() );
	}

	public function test_configuration_routes_need_a_help_desk_admin() {
		$routes = array(
			array( 'GET', '/members' ),
			array( 'POST', '/members' ),
			array( 'POST', '/settings' ),
			array( 'POST', '/teams' ),
			array( 'POST', '/canned' ),
			array( 'POST', '/custom-fields' ),
			array( 'GET', '/emails' ),
		);
		wp_set_current_user( $this->member() );
		foreach ( $routes as $route ) {
			$this->assertSame( 403, $this->api( $route[0], $route[1] )->get_status(), implode( ' ', $route ) );
		}
		wp_set_current_user( $this->member( 'admin' ) );
		$this->assertSame( 200, $this->api( 'GET', '/members' )->get_status() );
	}

	public function test_only_trash_and_spam_can_be_deleted() {
		$ticket = $this->ticket();
		wp_set_current_user( $this->member() );

		$this->assertSame( 400, $this->api( 'DELETE', '/tickets/' . $ticket->id )->get_status() );
		$this->assertNotNull( Tickets::get( $ticket->id ) );

		Tickets::update( $ticket->id, array( 'folder' => 'trash' ) );
		$this->assertSame( 200, $this->api( 'DELETE', '/tickets/' . $ticket->id )->get_status() );
		$this->assertNull( Tickets::get( $ticket->id ) );
	}

	public function test_bulk_changes_every_ticket() {
		$ids = array( (int) $this->ticket()->id, (int) $this->ticket()->id );
		wp_set_current_user( $this->member() );
		$this->api( 'POST', '/tickets/bulk', array( 'ids' => $ids, 'action' => 'status', 'value' => 'pending' ) );
		foreach ( $ids as $id ) {
			$this->assertSame( 'pending', Tickets::get( $id )->status );
		}
	}
}
