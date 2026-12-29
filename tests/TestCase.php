<?php

namespace CommunityDesk\Tests;

use CommunityDesk\Mcp;
use CommunityDesk\Team;
use CommunityDesk\Tickets;

/**
 * Shared helpers. Every test starts logged out with an empty mailbox, and
 * database changes are rolled back after it.
 */
abstract class TestCase extends \WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( 0 );
		reset_phpmailer_instance();
	}

	/** Create a ticket and return its row. */
	protected function ticket( $data = array() ) {
		$ticket = Tickets::create(
			$data + array(
				'email'   => 'customer@example.com',
				'name'    => 'Casey Customer',
				'subject' => 'Printer is broken',
				'message' => '<p>Please help.</p>',
			)
		);
		$this->assertNotWPError( $ticket );
		return $ticket;
	}

	/** Create a team member and return the user id. Role is agent or admin. */
	protected function member( $role = 'agent' ) {
		$user = self::factory()->user->create_and_get();
		Team::set_role( $user, $role );
		return $user->ID;
	}

	/** Call a communitydesk/v1 route as the current user. */
	protected function api( $method, $path, $params = array(), $headers = array() ) {
		$request = new \WP_REST_Request( $method, '/communitydesk/v1' . $path );
		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $params ) );
		}
		foreach ( $headers as $name => $value ) {
			$request->set_header( $name, $value );
		}
		return rest_do_request( $request );
	}

	/** Run an MCP tool with a member's token and return the JSON-RPC result. */
	protected function mcp_tool( $token, $name, $arguments = array() ) {
		$response = $this->api(
			'POST',
			'/mcp',
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => $name,
					'arguments' => $arguments,
				),
			),
			array( 'Authorization' => 'Bearer ' . $token )
		);
		$this->assertSame( 200, $response->get_status() );
		return $response->get_data()['result'];
	}

	/** Connect an AI agent for a new member and return its token. */
	protected function mcp_token( $role = 'agent' ) {
		return Mcp::connect( $this->member( $role ) );
	}

	/** Every address that was sent an email. */
	protected function mailed_to() {
		$out = array();
		foreach ( tests_retrieve_phpmailer_instance()->mock_sent as $mail ) {
			$out = array_merge( $out, array_column( $mail['to'], 0 ) );
		}
		return $out;
	}
}
