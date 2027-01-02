<?php

namespace CommunityDesk\Tests;

use CommunityDesk\Tickets;

/**
 * Saved ticket views.
 */
class ViewsTest extends TestCase {

	/** Save one view and return it as stored. */
	private function save( $view ) {
		$response = $this->api( 'POST', '/views', array( 'views' => array( $view + array( 'id' => '', 'name' => 'My view', 'filters' => array() ) ) ) );
		return $response->get_data()['views'][0];
	}

	private function ids( $view ) {
		return $this->api( 'GET', '/tickets', array( 'view' => 'view:' . $view['id'] ) )->get_data()['ids'];
	}

	public function test_a_view_combines_all_its_filters() {
		$match = $this->ticket( array( 'priority' => 'high', 'tags' => array( 'billing' ) ) );
		$this->ticket( array( 'priority' => 'high' ) );
		$this->ticket( array( 'tags' => array( 'billing' ) ) );
		wp_set_current_user( $this->member() );

		$view = $this->save(
			array(
				'filters' => array(
					array( 'field' => 'priority', 'value' => 'high' ),
					array( 'field' => 'tag', 'value' => 'billing' ),
				),
			)
		);
		$this->assertSame( 'My view', $view['name'] );
		$this->assertSame( array( (int) $match->id ), $this->ids( $view ) );
	}

	public function test_a_view_remembers_a_known_sort_order() {
		wp_set_current_user( $this->member() );
		$this->assertSame( 'priority', $this->save( array( 'order' => 'priority' ) )['order'] );
		$this->assertSame( 'desc', $this->save( array( 'order' => 'nope' ) )['order'] );
		$this->assertSame( 'desc', $this->save( array() )['order'] );
	}

	/**
	 * Fixed in 1.3.0. A view saved while Pending, Archive or another sidebar item was open
	 * only kept the added filters, so it listed tickets that were not on the screen.
	 *
	 * @group regression
	 */
	public function test_a_view_keeps_the_sidebar_item_it_was_saved_from() {
		$pending = $this->ticket( array( 'status' => 'pending' ) );
		$archive = $this->ticket();
		$this->ticket();
		Tickets::update( $archive->id, array( 'folder' => 'archive' ) );
		wp_set_current_user( $this->member() );

		$filters = array( array( 'field' => 'priority', 'value' => 'medium' ) );
		$this->assertSame( array( (int) $pending->id ), $this->ids( $this->save( array( 'base' => 'status:pending', 'filters' => $filters ) ) ) );
		$this->assertSame( array( (int) $archive->id ), $this->ids( $this->save( array( 'base' => 'folder:archive', 'filters' => $filters ) ) ) );
	}

	public function test_a_view_cannot_be_based_on_another_view() {
		wp_set_current_user( $this->member() );
		$view = $this->save( array( 'id' => 'loop', 'base' => 'view:loop' ) );
		$this->assertSame( 'all', $view['base'] );
		$this->assertSame( array(), $this->ids( $view ) );
	}

	public function test_menu_shows_the_tickets_that_wait_for_this_person() {
		global $menu;
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$label = function () {
			global $menu;
			$menu = array();
			( new \CommunityDesk\Admin() )->menu();
			return $menu ? reset( $menu )[0] : '';
		};
		$me = $this->member();
		wp_set_current_user( $me );
		$this->assertStringContainsString( 'count-0', $label() );

		$this->ticket();
		$mine  = $this->ticket();
		$other = $this->ticket();
		$spam  = $this->ticket();
		Tickets::update( $mine->id, array( 'agent_id' => $me ) );
		Tickets::update( $other->id, array( 'agent_id' => $this->member() ) );
		Tickets::update( $spam->id, array( 'folder' => 'spam' ) );
		$this->assertStringContainsString( 'count-2', $label() );

		// Answered, so it no longer waits. A new customer reply brings it back.
		Tickets::reply( $mine, 'agent', '<p>Hi</p>', array(), 'pending' );
		$this->assertStringContainsString( 'count-1', $label() );
		Tickets::reply( Tickets::get( $mine->id ), 'customer', '<p>Still broken</p>' );
		$this->assertStringContainsString( 'count-2', $label() );
	}
}
