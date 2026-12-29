<?php

namespace CommunityDesk\Tests;

use CommunityDesk\Settings;
use CommunityDesk\Ticket_Query;
use CommunityDesk\Tickets;

/**
 * Priority by user role, and sorting the list by priority.
 */
class PriorityTest extends TestCase {

	public function set_up() {
		parent::set_up();
		add_role( 'vip', 'VIP Customer', array( 'read' => true ) );
		$this->rules( array( 'vip' => 'urgent', 'subscriber' => 'low' ) );
	}

	public function tear_down() {
		remove_role( 'vip' );
		parent::tear_down();
	}

	private function rules( $rules ) {
		Settings::update( array_merge( Settings::get(), array( 'role_priorities' => $rules ) ) );
	}

	private function customer( $role ) {
		return self::factory()->user->create_and_get( array( 'role' => $role ) );
	}

	private function history( $ticket ) {
		return implode( "\n", wp_list_pluck( wp_list_filter( Tickets::messages( $ticket->id ), array( 'type' => 'event' ) ), 'body' ) );
	}

	public function test_form_ticket_gets_the_priority_of_the_role() {
		$data = $this->api(
			'POST',
			'/public/tickets',
			array(
				'email'    => $this->customer( 'vip' )->user_email,
				'subject'  => 'Help',
				'message'  => 'Hello',
				'priority' => 'low',
			)
		)->get_data();

		$ticket = Tickets::get_by_key( $data['key'] );
		$this->assertSame( 'urgent', $ticket->priority );
		$this->assertStringContainsString( 'VIP Customer', $this->history( $ticket ) );
	}

	public function test_customers_do_not_see_why_the_priority_was_set() {
		$ticket = $this->ticket( array( 'email' => $this->customer( 'vip' )->user_email ) );
		$this->assertStringNotContainsString( 'VIP', wp_json_encode( Tickets::messages( $ticket->id, true ) ) );
	}

	public function test_guests_and_roles_without_a_rule_stay_at_medium() {
		$guest  = $this->ticket();
		$author = $this->ticket( array( 'email' => $this->customer( 'author' )->user_email ) );
		$this->assertSame( 'medium', $guest->priority );
		$this->assertSame( 'medium', $author->priority );
		$this->assertStringNotContainsString( 'because of the role', $this->history( $author ) );
	}

	public function test_highest_priority_wins_with_several_roles() {
		$user = $this->customer( 'subscriber' );
		$user->add_role( 'vip' );
		$this->assertSame( 'urgent', $this->ticket( array( 'email' => $user->user_email ) )->priority );
	}

	public function test_a_chosen_priority_is_kept() {
		$email = $this->customer( 'vip' )->user_email;
		$this->assertSame( 'low', $this->ticket( array( 'email' => $email, 'priority' => 'low' ) )->priority );
	}

	public function test_filter_can_set_the_priority() {
		add_filter(
			'communitydesk_requester_priority',
			function ( $priority, $email ) {
				return 'big@example.com' === $email ? 'high' : $priority;
			},
			10,
			2
		);
		$this->assertSame( 'high', $this->ticket( array( 'email' => 'big@example.com' ) )->priority );
		$this->assertSame( 'medium', $this->ticket()->priority );
	}

	public function test_settings_keep_only_known_roles_and_priorities() {
		wp_set_current_user( $this->member( 'admin' ) );
		$save = function ( $settings ) {
			return $this->api( 'POST', '/settings', array( 'settings' => $settings ) )->get_data()['role_priorities'];
		};
		$rules = array( 'vip' => 'high', 'author' => '', 'editor' => 'nope', 'ghost' => 'high' );
		$this->assertSame( array( 'vip' => 'high' ), $save( array( 'role_priorities' => $rules ) ) );
		// Saving other settings leaves the rules alone.
		$this->assertSame( array( 'vip' => 'high' ), $save( array( 'per_page' => 30 ) ) );
	}

	public function test_priority_sort_puts_the_most_urgent_first_then_the_newest() {
		global $wpdb;
		$ids = array();
		foreach ( array( 'low', 'urgent', 'medium', 'urgent' ) as $i => $priority ) {
			$ids[ $i ] = (int) $this->ticket( array( 'priority' => $priority ) )->id;
			$wpdb->update( Tickets::table(), array( 'last_message_at' => "2026-01-1$i 10:00:00" ), array( 'id' => $ids[ $i ] ) );
		}
		$wpdb->update( Tickets::table(), array( 'last_message_at' => '2026-01-19 10:00:00' ), array( 'id' => $ids[0] ) );

		wp_set_current_user( $this->member() );
		$data = $this->api( 'GET', '/tickets', array( 'order' => 'priority' ) )->get_data();
		$want = array( $ids[3], $ids[1], $ids[2], $ids[0] );
		$this->assertSame( $want, $data['ids'] );
		$this->assertSame( $want, wp_list_pluck( $data['tickets'], 'id' ) );
	}
}
