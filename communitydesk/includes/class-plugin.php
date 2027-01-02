<?php
/**
 * Main plugin class.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Wires every part of the plugin together.
 */
final class Plugin {

	/**
	 * Single instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the instance, booting it on first call.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	private function __construct() {
		Installer::maybe_upgrade();

		( new Rest_Admin() )->register();
		( new Rest_Public() )->register();
		( new Admin() )->register();
		( new Frontend() )->register();
		( new Branding() )->register();
		( new Mcp() )->register();
		( new Mailbox() )->register();

		/**
		 * Fires once the plugin is loaded. The safe place for add-ons to hook in.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'communitydesk_loaded', $this );
	}
}
