<?php
/**
 * Plugin Name:       CommunityDesk: Help Desk and Support Ticket System with AI Agents MCP Support
 * Plugin URI:        https://github.com/hamza-mairaj/CommunityDesk
 * Description:       Free help desk and support ticket system for WordPress. Answer tickets in wp-admin or from your AI agent over MCP.
 * Version:           1.4.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Hamza
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       communitydesk
 *
 * @package CommunityDesk
 */

defined( 'ABSPATH' ) || exit;

define( 'CDESK_VERSION', '1.4.0' );
define( 'CDESK_DB_VERSION', '4' );
define( 'CDESK_FILE', __FILE__ );
define( 'CDESK_DIR', plugin_dir_path( __FILE__ ) );
define( 'CDESK_URL', plugin_dir_url( __FILE__ ) );

/**
 * Load CommunityDesk\Some_Class from includes/class-some-class.php.
 */
spl_autoload_register(
	function ( $class ) {
		$prefix = 'CommunityDesk\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$name = strtolower( str_replace( '_', '-', substr( $class, strlen( $prefix ) ) ) );
		$file = CDESK_DIR . 'includes/class-' . $name . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

require_once CDESK_DIR . 'includes/functions.php';

register_activation_hook( __FILE__, array( 'CommunityDesk\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CommunityDesk\\Mailbox', 'unschedule' ) );

add_action( 'plugins_loaded', array( 'CommunityDesk\\Plugin', 'instance' ) );
