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

	public function test_agents_find_users_for_a_new_ticket() {
		for ( $i = 1; $i <= 10; $i++ ) {
			self::factory()->user->create( array( 'display_name' => "Findme $i", 'user_email' => "findme$i@example.com" ) );
		}
		$search = function ( $text ) {
			return $this->api( 'GET', '/users', array( 'search' => $text ) );
		};
		$this->assertSame( 401, $search( 'findme' )->get_status() );
		wp_set_current_user( self::factory()->user->create() );
		$this->assertSame( 403, $search( 'findme' )->get_status() );

		wp_set_current_user( $this->member() );
		$this->assertSame( array( array( 'name' => 'Findme 7', 'email' => 'findme7@example.com' ) ), $search( 'dme7@exam' )->get_data() );
		$this->assertSame( 'Findme 1', $search( 'FINDME 1' )->get_data()[0]['name'] );
		$this->assertCount( 8, $search( 'findme' )->get_data(), 'Never the whole list.' );
		foreach ( array( '', 'f', '*', '***', ' * ' ) as $text ) {
			$this->assertSame( array(), $search( $text )->get_data() );
		}
	}

	public function test_ai_agents_cannot_search_users() {
		$token = $this->mcp_token();
		$call  = function ( $path ) use ( $token ) {
			return wp_json_encode( $this->mcp_tool( $token, 'api_request', array( 'method' => 'GET', 'path' => $path, 'params' => array( 'search' => 'example' ) ) ) );
		};
		$this->assertStringContainsString( 'handle', $call( '/counts' ), 'The tool itself works.' );
		$this->assertStringContainsString( '"isError":true', $call( '/users' ) );
	}
}
