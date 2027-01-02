<?php

namespace CommunityDesk\Tests;

use CommunityDesk\Emails;

/**
 * Email templates and their placeholders.
 */
class EmailsTest extends TestCase {

	/** Placeholders listed for a template on the Email templates screen. */
	private function listed( $key ) {
		wp_set_current_user( $this->member( 'admin' ) );
		$templates = array_column( $this->api( 'GET', '/emails' )->get_data(), null, 'key' );
		return $templates[ $key ]['placeholders'];
	}

	private function last_body() {
		$sent = tests_retrieve_phpmailer_instance()->mock_sent;
		return quoted_printable_decode( end( $sent )['body'] );
	}

	/**
	 * Fixed in 1.3.0. Every template listed every placeholder, also those that stay empty in it.
	 *
	 * @group regression
	 */
	public function test_each_template_lists_only_placeholders_that_work_in_it() {
		$this->assertSame( array( '{brand_name}', '{site_name}', '{requester_email}', '{ticket_list}' ), $this->listed( 'ticket_links' ) );
		foreach ( array( 'ticket_solved', 'ticket_assigned' ) as $key ) {
			$this->assertNotContains( '{message}', $this->listed( $key ), $key );
		}
		foreach ( array( 'new_ticket_customer', 'agent_reply', 'new_ticket_agents', 'customer_reply_agent', 'private_note' ) as $key ) {
			$this->assertContains( '{message}', $this->listed( $key ), $key );
			$this->assertNotContains( '{ticket_list}', $this->listed( $key ), $key );
		}
	}

	public function test_listed_placeholders_are_filled_in_the_ticket_links_email() {
		$ticket = $this->ticket();
		$body   = '';
		foreach ( $this->listed( 'ticket_links' ) as $placeholder ) {
			$body .= '<p>[' . $placeholder . ']</p>';
		}
		update_option( 'cdesk_email_templates', array( 'ticket_links' => array( 'enabled' => true, 'subject' => 'Links', 'body' => $body ) ) );
		Emails::send_ticket_links( 'customer@example.com', array( $ticket ) );
		$this->assertStringNotContainsString( '[]', $this->last_body() );
		$this->assertStringContainsString( $ticket->ticket_key, $this->last_body() );
	}

	public function test_listed_placeholders_are_known_and_filled_for_a_ticket() {
		$agent  = $this->member();
		$ticket = $this->ticket( array( 'agent_id' => $agent ) );
		$vars   = Emails::vars( $ticket, array( 'message' => 'Hello' ) );
		foreach ( $this->listed( 'agent_reply' ) as $placeholder ) {
			$this->assertArrayHasKey( $placeholder, $vars );
			$this->assertNotSame( '', (string) $vars[ $placeholder ], $placeholder );
		}
	}

	public function test_placeholders_from_add_ons_are_listed() {
		add_filter(
			'communitydesk_email_placeholders',
			function ( $placeholders ) {
				$placeholders['{order_id}'] = 'Order';
				return $placeholders;
			}
		);
		$this->assertContains( '{order_id}', $this->listed( 'agent_reply' ) );
	}

	public function test_emails_have_a_plain_layout_without_boxes() {
		$body = \CommunityDesk\Emails::templates()['agent_reply']['default']['body'];
		$html = \CommunityDesk\Emails::layout( \CommunityDesk\Emails::render_body( $body, \CommunityDesk\Emails::sample_vars() ) );
		$this->assertDoesNotMatchRegularExpression( '/border[^:]*:\s*\d+px|<hr/', $html );
		// A line someone added to a template still shows.
		$this->assertStringContainsString( 'border-top:1px', \CommunityDesk\Emails::layout( 'a<hr>b' ) );
	}
}
