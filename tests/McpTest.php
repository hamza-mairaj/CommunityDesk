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

	/** Call a tool that writes to a customer, and return the code of its draft. */
	private function draft_code( $token, $tool, $args ) {
		$data = json_decode( $this->mcp_tool( $token, $tool, $args )['content'][0]['text'], true );
		$this->assertFalse( $data['sent'] );
		return $data['draft_code'];
	}

	public function test_a_reply_is_a_draft_until_its_exact_text_is_confirmed() {
		$ticket = $this->ticket();
		$other  = $this->ticket();
		$token  = $this->mcp_token();
		$args   = array( 'ticket' => $ticket->ticket_key, 'body' => 'Hello', 'type' => 'reply', 'status' => 'solved' );
		$count  = count( Tickets::messages( $ticket->id ) );
		reset_phpmailer_instance();

		$code = $this->draft_code( $token, 'reply_to_ticket', $args );
		$this->draft_code( $token, 'reply_to_ticket', $args + array( 'draft_code' => 'wrong' ) );
		$this->draft_code( $token, 'reply_to_ticket', array( 'body' => 'Other text', 'draft_code' => $code ) + $args );
		$this->draft_code( $token, 'reply_to_ticket', array( 'ticket' => $other->ticket_key, 'draft_code' => $code ) + $args );
		// Anything that is not a note goes to the customer.
		$this->draft_code( $token, 'reply_to_ticket', array( 'type' => 'agent' ) + $args );
		$this->assertCount( $count, Tickets::messages( $ticket->id ) );
		$this->assertSame( 'open', Tickets::get( $ticket->id )->status );
		$this->assertSame( array(), $this->mailed_to() );

		$this->mcp_tool( $token, 'reply_to_ticket', $args + array( 'draft_code' => $code ) );
		$this->assertContains( 'agent', wp_list_pluck( Tickets::messages( $ticket->id ), 'type' ) );
		$this->assertContains( 'customer@example.com', $this->mailed_to() );
	}

	public function test_private_notes_need_no_confirmation() {
		$ticket = $this->ticket();
		$this->mcp_tool( $this->mcp_token(), 'reply_to_ticket', array( 'ticket' => $ticket->ticket_key, 'body' => 'Team only', 'type' => 'note' ) );
		$this->assertContains( 'note', wp_list_pluck( Tickets::messages( $ticket->id ), 'type' ) );
	}

	public function test_a_new_ticket_written_to_the_customer_is_a_draft_first() {
		$token = $this->mcp_token();
		$args  = array( 'email' => 'new@example.com', 'subject' => 'Your order', 'message' => 'It shipped', 'as_agent' => true );
		$code  = $this->draft_code( $token, 'create_ticket', $args );
		$this->assertSame( array(), communitydesk_get_tickets( array( 'requester_email' => 'new@example.com' ) ) );
		$this->draft_code( $token, 'create_ticket', array( 'email' => 'else@example.com', 'draft_code' => $code ) + $args );

		// The general tool is not a way around it.
		$result = $this->mcp_tool( $token, 'api_request', array( 'method' => 'post', 'path' => '/Tickets', 'body' => $args ) );
		$this->assertTrue( $result['isError'] ?? false );

		$this->mcp_tool( $token, 'create_ticket', $args + array( 'draft_code' => $code ) );
		$this->assertCount( 1, communitydesk_get_tickets( array( 'requester_email' => 'new@example.com' ) ) );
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
		$token  = $this->mcp_token();
		$args   = array( 'ticket' => $ticket->ticket_key, 'body' => 'Hello', 'type' => 'reply' );
		$this->mcp_tool( $token, 'reply_to_ticket', $args + array( 'draft_code' => $this->draft_code( $token, 'reply_to_ticket', $args ) ) );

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
	 * Fixed in 1.3.0. The two tickets were swapped, so the ticket to keep went to the trash.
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
