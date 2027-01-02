<?php
/**
 * Removes plugin data when the plugin is deleted, if the admin chose to.
 *
 * @package CommunityDesk
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$cdesk_settings = get_option( 'cdesk_settings', array() );
if ( empty( $cdesk_settings['delete_data'] ) ) {
	return;
}

global $wpdb;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}cdesk_messages" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}cdesk_tickets" );
// phpcs:enable

foreach ( array( 'cdesk_settings', 'cdesk_views', 'cdesk_canned', 'cdesk_teams', 'cdesk_custom_fields', 'cdesk_email_templates', 'cdesk_db_version', 'cdesk_mailbox', 'cdesk_mailbox_state', 'cdesk_mailbox_lock' ) as $cdesk_option ) {
	delete_option( $cdesk_option );
}

foreach ( get_users( array( 'capability' => 'cdesk_agent' ) ) as $cdesk_user ) {
	$cdesk_user->remove_cap( 'cdesk_agent' );
	$cdesk_user->remove_cap( 'cdesk_admin' );
}
delete_metadata( 'user', 0, 'cdesk_auto_assign', '', true );
delete_metadata( 'user', 0, 'cdesk_mcp', '', true );
delete_metadata( 'user', 0, 'cdesk_signature', '', true );
delete_metadata( 'user', 0, 'cdesk_public_name', '', true );
delete_option( 'cdesk_auto_assign_last' );
wp_clear_scheduled_hook( 'cdesk_check_mailbox' );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_cdesk\_rl\_%' OR option_name LIKE '\_transient\_timeout\_cdesk\_rl\_%'" );

// Attachments.
$cdesk_uploads = wp_upload_dir();
$cdesk_dir     = $cdesk_uploads['basedir'] . '/communitydesk';
if ( is_dir( $cdesk_dir ) ) {
	$cdesk_items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $cdesk_dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $cdesk_items as $cdesk_item ) {
		$cdesk_item->isDir() && ! $cdesk_item->isLink() ? rmdir( $cdesk_item->getPathname() ) : wp_delete_file( $cdesk_item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
	rmdir( $cdesk_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}
