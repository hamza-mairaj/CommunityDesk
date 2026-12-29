<?php

namespace CommunityDesk\Tests;

use CommunityDesk\Settings;
use CommunityDesk\Team;
use CommunityDesk\Ticket_Query;
use CommunityDesk\Tickets;

/**
 * Creating, replying to, updating, merging, deleting and listing tickets.
 */
class TicketsTest extends TestCase {

	public function test_create_stores_the_ticket_and_its_first_message() {
		$ticket   = $this->ticket();
		$messages = Tickets::messages( $ticket->id );

		$this->assertSame( 'open', $ticket->status );
		$this->assertSame( 'inbox', $ticket->folder );
		$this->assertSame( 'customer', $messages[0]['type'] );
		$this->assertContains( 'customer@example.com', $this->mailed_to() );
	}

	public function test_create_rejects_an_invalid_email_and_an_empty_subject() {
		$this->assertWPError( communitydesk_create_ticket( array( 'email' => 'nope', 'subject' => 'Hi' ) ) );
		$this->assertWPError( communitydesk_create_ticket( array( 'email' => 'a@example.com', 'subject' => ' ' ) ) );
	}

	public function test_scripts_are_removed_from_messages() {
		$ticket = $this->ticket( array( 'message' => '<p>Hi</p><script>alert(1)</script>' ) );
		$this->assertStringNotContainsString( '<script', Tickets::messages( $ticket->id )[0]['body'] );
	}

	public function test_customer_reply_reopens_a_solved_archived_ticket() {
		$ticket = $this->ticket();
		Tickets::update( $ticket->id, array( 'status' => 'solved', 'folder' => 'archive' ) );

		Tickets::reply( Tickets::get( $ticket->id ), 'customer', '<p>Still broken</p>' );

		$ticket = Tickets::get( $ticket->id );
		$this->assertSame( 'open', $ticket->status );
		$this->assertSame( 'inbox', $ticket->folder );
	}

	public function test_agent_reply_is_emailed_to_the_customer_but_a_note_is_not() {
		$ticket = $this->ticket();
		wp_set_current_user( $this->member() );

		reset_phpmailer_instance();
		Tickets::reply( $ticket, 'note', '<p>Internal</p>' );
		$this->assertNotContains( 'customer@example.com', $this->mailed_to() );

		Tickets::reply( $ticket, 'agent', '<p>Hello</p>' );
		$this->assertContains( 'customer@example.com', $this->mailed_to() );
	}

	public function test_notes_and_history_are_left_out_of_public_messages() {
		$ticket = $this->ticket();
		wp_set_current_user( $this->member() );
		Tickets::reply( $ticket, 'note', '<p>Internal</p>' );
		Tickets::log_event( $ticket->id, 'Something happened' );

		$types = wp_list_pluck( Tickets::messages( $ticket->id, true ), 'type' );
		$this->assertNotContains( 'note', $types );
		$this->assertNotContains( 'event', $types );
	}

	public function test_tickets_can_only_be_assigned_to_team_members() {
		$ticket = $this->ticket();
		$this->assertWPError( Tickets::update( $ticket->id, array( 'agent_id' => self::factory()->user->create() ) ) );

		$agent = $this->member();
		$this->assertSame( $agent, (int) Tickets::update( $ticket->id, array( 'agent_id' => $agent ) )->agent_id );
	}

	public function test_auto_assign_takes_turns() {
		$first  = $this->member();
		$second = $this->member();
		Team::set_auto_assign( $first, true );
		Team::set_auto_assign( $second, true );

		$got = array( (int) $this->ticket()->agent_id, (int) $this->ticket()->agent_id, (int) $this->ticket()->agent_id );
		$this->assertSame( array( $first, $second, $first ), $got );
	}

	public function test_merge_moves_messages_and_trashes_the_source() {
		$source = $this->ticket( array( 'message' => '<p>From source</p>' ) );
		$target = $this->ticket();

		Tickets::merge( $source->id, $target->id );

		$this->assertSame( 'trash', Tickets::get( $source->id )->folder );
		$this->assertSame( 'inbox', Tickets::get( $target->id )->folder );
		$this->assertStringContainsString( 'From source', wp_json_encode( Tickets::messages( $target->id ) ) );
	}

	public function test_delete_removes_the_ticket_and_its_messages() {
		$ticket = $this->ticket();
		$this->assertTrue( Tickets::delete( $ticket->id ) );
		$this->assertNull( Tickets::get( $ticket->id ) );
		$this->assertSame( array(), Tickets::messages( $ticket->id ) );
	}

	public function test_custom_fields_keep_only_defined_keys_and_options() {
		update_option(
			'cdesk_custom_fields',
			array( array( 'key' => 'plan', 'label' => 'Plan', 'type' => 'select', 'options' => array( 'Free', 'Pro' ), 'on_form' => 1, 'required' => 0 ) )
		);
		$this->assertSame( array( 'plan' => 'Pro' ), Tickets::clean_custom_fields( array( 'plan' => 'Pro', 'other' => 'x' ) ) );
		$this->assertSame( array(), Tickets::clean_custom_fields( array( 'plan' => 'Hacked' ) ) );
	}

	public function test_list_filters_by_view_filter_and_search() {
		$urgent = $this->ticket( array( 'subject' => 'Payment failed', 'priority' => 'urgent' ) );
		$other  = $this->ticket();
		Tickets::update( $other->id, array( 'folder' => 'archive' ) );

		$ids = function ( $args ) {
			return Ticket_Query::run( $args )['ids'];
		};
		$this->assertSame( array( (int) $urgent->id ), $ids( array( 'view' => 'all' ) ) );
		$this->assertSame( array( (int) $other->id ), $ids( array( 'view' => 'folder:archive' ) ) );
		$this->assertSame( array( (int) $urgent->id ), $ids( array( 'search' => 'Payment' ) ) );
		$this->assertSame( array(), $ids( array( 'filters' => array( array( 'field' => 'priority', 'value' => 'low' ) ) ) ) );
	}

	/**
	 * Keys use letters and digits, so a key can be all digits and look like an id.
	 */
	public function test_an_all_digit_key_is_found_by_key_before_id() {
		global $wpdb;
		$ticket = $this->ticket();
		$wpdb->update( Tickets::table(), array( 'ticket_key' => '234567' ), array( 'id' => $ticket->id ) );
		$this->assertSame( (int) $ticket->id, communitydesk_get_ticket( '234567' )['id'] );
	}
}
