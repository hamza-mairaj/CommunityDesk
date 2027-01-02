<?php
/**
 * Activation and database setup.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Creates tables, default options and the support page.
 */
class Installer {

	/**
	 * Run on plugin activation.
	 */
	public static function activate() {
		self::create_tables();

		// Site administrators become help desk admins.
		foreach ( get_users( array( 'role' => 'administrator' ) ) as $user ) {
			$user->add_cap( Team::CAP_AGENT );
			$user->add_cap( Team::CAP_ADMIN );
		}

		Settings::install_defaults();
		self::create_support_page();
	}

	/**
	 * Create or update tables when the schema version changes.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'cdesk_db_version' ) !== CDESK_DB_VERSION ) {
			self::create_tables();
		}
	}

	/**
	 * Create the tickets and messages tables.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset  = $wpdb->get_charset_collate();
		$tickets  = $wpdb->prefix . 'cdesk_tickets';
		$messages = $wpdb->prefix . 'cdesk_messages';

		dbDelta(
			"CREATE TABLE $tickets (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  ticket_key varchar(12) NOT NULL,
  subject varchar(255) NOT NULL DEFAULT '',
  requester_name varchar(190) NOT NULL DEFAULT '',
  requester_email varchar(190) NOT NULL DEFAULT '',
  cc text NULL,
  agent_id bigint(20) unsigned NOT NULL DEFAULT 0,
  team_id varchar(20) NOT NULL DEFAULT '',
  followers varchar(255) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'open',
  folder varchar(20) NOT NULL DEFAULT 'inbox',
  priority varchar(20) NOT NULL DEFAULT 'medium',
  source varchar(20) NOT NULL DEFAULT 'portal',
  language varchar(40) NOT NULL DEFAULT '',
  rating varchar(10) NOT NULL DEFAULT '',
  tags varchar(500) NOT NULL DEFAULT '',
  custom_fields longtext NULL,
  has_attachments tinyint(1) NOT NULL DEFAULT 0,
  access_token varchar(64) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  last_message_at datetime NOT NULL,
  last_activity_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY ticket_key (ticket_key),
  KEY requester_email (requester_email),
  KEY status (status),
  KEY folder (folder),
  KEY agent_id (agent_id),
  KEY last_message_at (last_message_at)
) $charset;"
		);

		dbDelta(
			"CREATE TABLE $messages (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  ticket_id bigint(20) unsigned NOT NULL,
  type varchar(20) NOT NULL DEFAULT 'customer',
  author_id bigint(20) unsigned NOT NULL DEFAULT 0,
  author_name varchar(190) NOT NULL DEFAULT '',
  author_email varchar(190) NOT NULL DEFAULT '',
  body longtext NULL,
  attachments text NULL,
  ai_client varchar(100) NOT NULL DEFAULT '',
  email_id varchar(32) NOT NULL DEFAULT '',
  quoted longtext NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY ticket_id (ticket_id),
  KEY email_id (email_id)
) $charset;"
		);

		// Version 2 dropped the separate contact form source.
		$wpdb->query( "UPDATE $tickets SET source = 'portal' WHERE source = 'contact_form'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		update_option( 'cdesk_db_version', CDESK_DB_VERSION );
	}

	/**
	 * Create a page holding the shortcode, once.
	 */
	private static function create_support_page() {
		$settings = Settings::get();
		if ( ! empty( $settings['portal_page'] ) && get_post( $settings['portal_page'] ) ) {
			return;
		}
		$page_id = wp_insert_post(
			array(
				'post_title'   => __( 'Support', 'communitydesk' ),
				'post_content' => '<!-- wp:shortcode -->[communitydesk]<!-- /wp:shortcode -->',
				'post_status'  => 'publish',
				'post_type'    => 'page',
			)
		);
		if ( $page_id && ! is_wp_error( $page_id ) ) {
			$settings['portal_page'] = (int) $page_id;
			Settings::update( $settings );
		}
	}
}
