<?php

namespace CommunityDesk\Tests;

use CommunityDesk\Mcp;
use CommunityDesk\Team;
use CommunityDesk\Tickets;

/**
 * MCP server: tokens, tools and what AI agents may not do.
 */
class McpTest extends TestCase {

	private function status( $token ) {
		return $this->api(
			'POST',
			'/mcp',
			array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping' ),
			array( 'Authorization' => 'Bearer ' . $token )
		)->get_status();
	}

	public function test_only_a_current_token_is_accepted() {
		$user  = $this->member();
		$token = Mcp::connect( $user );
		$this->assertSame( 200, $this->status( $token ) );
		$this->assertSame( 401, $this->status( $token . 'x' ) );

		Mcp::revoke( $user );
		$this->assertSame( 401, $this->status( $token ) );
	}

	public function test_token_stops_working_when_the_member_is_removed() {
		$user  = $this->member();
		$token = Mcp::connect( $user );
		Team::remove_member( $user );
		$this->assertSame( 401, $this->status( $token ) );
	}

	public function test_token_is_not_stored_in_plain_text() {
		$user  = $this->member();
		$token = Mcp::connect( $user );
		$this->assertStringNotContainsString( $token, wp_json_encode( get_user_meta( $user ) ) );
	}

	public function test_replies_are_labeled_as_written_by_ai() {
		$ticket = $this->ticket();
		$this->mcp_tool( $this->mcp_token(), 'reply_to_ticket', array( 'ticket' => $ticket->ticket_key, 'body' => 'Hello', 'type' => 'reply' ) );

		$messages = Tickets::messages( $ticket->id, true );
		$reply    = end( $messages );
		$this->assertSame( 'agent', $reply['type'] );
		$this->assertNotNull( $reply['ai_client'] );
	}

	/**
	 * Fixed in 1.2.2. The api_request tool reached every admin route, so an admin's
	 * AI agent could manage members and settings.
	 *
	 * @group regression
	 */
	public function test_ai_agents_cannot_reach_configuration_routes() {
		$token = $this->mcp_token( 'admin' );
		foreach ( array( '/members', '/MEMBERS', 'settings', '/teams', '/emails', '/custom-fields', '/me/mcp', '/tickets/../settings' ) as $path ) {
			$result = $this->mcp_tool( $token, 'api_request', array( 'method' => 'GET', 'path' => $path ) );
			$this->assertTrue( $result['isError'] ?? false, $path );
			$this->assertStringContainsString( 'not available to AI agents', $result['content'][0]['text'], $path );
		}
		$this->assertArrayNotHasKey( 'isError', $this->mcp_tool( $token, 'api_request', array( 'method' => 'GET', 'path' => '/counts' ) ) );
	}

	/**
	 * Found after 1.2.2. The two tickets were swapped, so the ticket to keep went to the trash.
	 *
	 * @group regression
	 */
	public function test_merge_keeps_the_ticket_the_agent_asked_to_keep() {
		$keep  = $this->ticket();
		$merge = $this->ticket();
		$this->mcp_tool( $this->mcp_token(), 'merge_tickets', array( 'ticket' => $keep->ticket_key, 'merge' => $merge->ticket_key ) );

		$this->assertSame( 'inbox', Tickets::get( $keep->id )->folder );
		$this->assertSame( 'trash', Tickets::get( $merge->id )->folder );
	}
}
