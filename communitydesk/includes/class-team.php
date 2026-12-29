<?php
/**
 * Team members and their access.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Team members are WordPress users holding the agent capability.
 */
class Team {

	const CAP_AGENT       = 'cdesk_agent';
	const CAP_ADMIN       = 'cdesk_admin';
	const META_AUTOASSIGN = 'cdesk_auto_assign';
	const META_SIGNATURE  = 'cdesk_signature';
	const META_NAME       = 'cdesk_public_name';

	/**
	 * Is the user a team member.
	 *
	 * @param int|null $user_id User id. The current user when not given.
	 * @return bool
	 */
	public static function is_agent( $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		return $user_id > 0 && user_can( $user_id, self::CAP_AGENT );
	}

	/**
	 * Can the current user change help desk access of this user.
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	public static function can_manage( $user_id ) {
		return current_user_can( self::CAP_ADMIN ) && current_user_can( 'edit_user', (int) $user_id );
	}

	/**
	 * All team members.
	 *
	 * @return array
	 */
	public static function agents() {
		$users = get_users(
			array(
				'capability' => self::CAP_AGENT,
				'orderby'    => 'display_name',
			)
		);
		return array_map( array( __CLASS__, 'format' ), $users );
	}

	/**
	 * Agent data for the browser.
	 *
	 * @param \WP_User $user User.
	 * @return array|null
	 */
	public static function format( $user ) {
		if ( ! $user instanceof \WP_User ) {
			return null;
		}
		return array(
			'id'       => (int) $user->ID,
			'name'     => $user->display_name,
			'public_name' => self::public_name( $user->ID ),
			'email'    => $user->user_email,
			'initials' => Util::initials( $user->display_name ),
			'color'    => Util::color( $user->user_email ),
			'role'     => user_can( $user, self::CAP_ADMIN ) ? 'admin' : 'agent',
			'teams'       => self::team_ids( $user->ID ),
			'auto_assign' => (bool) get_user_meta( $user->ID, self::META_AUTOASSIGN, true ),
			// AI agent connection details, only for help desk admins and the member themselves.
			'mcp'         => current_user_can( self::CAP_ADMIN ) || get_current_user_id() === (int) $user->ID ? Mcp::summary( $user->ID ) : null,
		);
	}

	/**
	 * Team ids the user belongs to.
	 *
	 * @param int $user_id User id.
	 * @return array
	 */
	public static function team_ids( $user_id ) {
		$ids = array();
		foreach ( Settings::teams() as $team ) {
			if ( in_array( (int) $user_id, array_map( 'intval', $team['members'] ), true ) ) {
				$ids[] = $team['id'];
			}
		}
		return $ids;
	}

	/**
	 * Add a member. Uses an existing user with that email or creates one.
	 *
	 * @param string $email Email.
	 * @param string $name  Display name for a new user.
	 * @param string $role  agent or admin.
	 * @return \WP_User|\WP_Error
	 */
	public static function add_member( $email, $name, $role ) {
		$email = sanitize_email( $email );
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'communitydesk_email', __( 'Please enter a valid email address.', 'communitydesk' ) );
		}
		$user = get_user_by( 'email', $email );
		if ( $user && ! self::can_manage( $user->ID ) ) {
			return new \WP_Error( 'cdesk_forbidden', __( 'You are not allowed to change this user.', 'communitydesk' ) );
		}
		if ( ! $user ) {
			if ( ! current_user_can( 'create_users' ) ) {
				return new \WP_Error( 'cdesk_forbidden', __( 'You are not allowed to create users. Ask a site administrator to create the account first.', 'communitydesk' ) );
			}
			$login = sanitize_user( current( explode( '@', $email ) ), true );
			$base  = $login ? $login : 'agent';
			$i     = 1;
			while ( username_exists( $login ) || '' === $login ) {
				$login = $base . $i++;
			}
			$user_id = wp_insert_user(
				array(
					'user_login'   => $login,
					'user_email'   => $email,
					'display_name' => sanitize_text_field( $name ? $name : $login ),
					'first_name'   => sanitize_text_field( $name ),
					'user_pass'    => wp_generate_password( 24 ),
					'role'         => get_option( 'default_role', 'subscriber' ),
				)
			);
			if ( is_wp_error( $user_id ) ) {
				return $user_id;
			}
			wp_new_user_notification( $user_id, null, 'user' );
			$user = get_userdata( $user_id );
		}
		self::set_role( $user, $role );

		/**
		 * Fires after a user joins the help desk team.
		 *
		 * @param \WP_User $user User.
		 * @param string   $role agent or admin.
		 */
		do_action( 'communitydesk_member_added', $user, $role );
		return $user;
	}

	/**
	 * Give a user the agent role or the admin role.
	 *
	 * @param \WP_User $user User.
	 * @param string   $role agent or admin.
	 */
	public static function set_role( $user, $role ) {
		$user->add_cap( self::CAP_AGENT );
		if ( 'admin' === $role ) {
			$user->add_cap( self::CAP_ADMIN );
		} else {
			$user->remove_cap( self::CAP_ADMIN );
		}
	}

	/**
	 * The name customers see for a member. Kept after a member leaves, so their
	 * earlier replies do not start to show the real name.
	 *
	 * @param int $user_id User id.
	 * @return string The display name when no other name is set, empty for an unknown user.
	 */
	public static function public_name( $user_id ) {
		$name = (string) get_user_meta( $user_id, self::META_NAME, true );
		$user = '' === $name ? get_userdata( $user_id ) : null;
		return $user ? $user->display_name : $name;
	}

	/**
	 * Save the name customers see for a member. The WordPress user is not changed.
	 *
	 * @param int    $user_id User id.
	 * @param string $name    Name, empty to show the display name.
	 */
	public static function set_public_name( $user_id, $name ) {
		$name = mb_substr( sanitize_text_field( $name ), 0, 190 );
		if ( '' === $name ) {
			delete_user_meta( $user_id, self::META_NAME );
		} else {
			update_user_meta( $user_id, self::META_NAME, wp_slash( $name ) );
		}
	}

	/**
	 * A member's reply signature, as safe HTML.
	 *
	 * @param int $user_id User id.
	 * @return string Empty when not set.
	 */
	public static function signature( $user_id ) {
		return (string) get_user_meta( $user_id, self::META_SIGNATURE, true );
	}

	/**
	 * Save a member's reply signature. Plain text is turned into paragraphs.
	 *
	 * @param int    $user_id User id.
	 * @param string $text    Signature.
	 */
	public static function set_signature( $user_id, $text ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			delete_user_meta( $user_id, self::META_SIGNATURE );
			return;
		}
		update_user_meta( $user_id, self::META_SIGNATURE, Util::clean_html( wp_strip_all_tags( $text ) === $text ? Util::text_to_html( $text ) : $text ) );
	}

	/**
	 * Turn automatic assignment of new tickets on or off for a member.
	 *
	 * @param int  $user_id User id.
	 * @param bool $enabled On or off.
	 */
	public static function set_auto_assign( $user_id, $enabled ) {
		if ( $enabled ) {
			update_user_meta( $user_id, self::META_AUTOASSIGN, 1 );
		} else {
			delete_user_meta( $user_id, self::META_AUTOASSIGN );
		}
	}

	/**
	 * The member who gets the next new ticket. Members with auto assign on
	 * take turns in a fixed order, so work is shared evenly.
	 *
	 * @return int User id, or 0 when nobody has auto assign on.
	 */
	public static function next_auto_assignee() {
		$ids = get_users(
			array(
				'capability' => self::CAP_AGENT,
				'meta_key'   => self::META_AUTOASSIGN, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => 1, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'orderby'    => 'ID',
				'order'      => 'ASC',
				'fields'     => 'ID',
			)
		);
		/**
		 * Filters the members who take turns receiving new tickets.
		 *
		 * @param int[] $ids User ids in turn order.
		 */
		$ids = array_map( 'intval', (array) apply_filters( 'communitydesk_auto_assign_pool', $ids ) );
		if ( ! $ids ) {
			return 0;
		}
		$last = (int) get_option( 'cdesk_auto_assign_last', 0 );
		$next = $ids[0];
		foreach ( $ids as $id ) {
			if ( $id > $last ) {
				$next = $id;
				break;
			}
		}
		update_option( 'cdesk_auto_assign_last', $next, false );
		return $next;
	}

	/**
	 * Remove a member's access and unassign their open tickets.
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	public static function remove_member( $user_id ) {
		global $wpdb;
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		$user->remove_cap( self::CAP_AGENT );
		$user->remove_cap( self::CAP_ADMIN );
		delete_user_meta( $user_id, self::META_AUTOASSIGN );
		Mcp::revoke( $user_id );

		$teams = Settings::teams();
		foreach ( $teams as &$team ) {
			$team['members'] = array_values( array_diff( array_map( 'intval', $team['members'] ), array( (int) $user_id ) ) );
		}
		unset( $team );
		update_option( 'cdesk_teams', $teams );

		$wpdb->update( Tickets::table(), array( 'agent_id' => 0 ), array( 'agent_id' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		/**
		 * Fires after a user leaves the help desk team. Their tickets are already unassigned.
		 *
		 * @param \WP_User $user User.
		 */
		do_action( 'communitydesk_member_removed', $user );
		return true;
	}
}
