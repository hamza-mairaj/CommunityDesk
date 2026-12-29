<?php
/**
 * WordPress config for the tests. Defaults fit this Local site.
 * Elsewhere, set the CDESK_TEST_* environment variables.
 *
 * The tests wipe their database, so it must never be the one a site uses.
 */

$cdesk_env = function ( $name, $fallback ) {
	$value = getenv( 'CDESK_TEST_' . $name );
	return false === $value ? $fallback : $value;
};

define( 'ABSPATH', rtrim( $cdesk_env( 'WP_PATH', dirname( __DIR__, 3 ) ), '/' ) . '/' );

// Keep the site's real plugins, themes and uploads out of the tests.
define( 'WP_CONTENT_DIR', __DIR__ . '/.tmp/wp-content' );
define( 'WP_PLUGIN_DIR', dirname( __DIR__ ) );
foreach ( array( 'themes', 'uploads' ) as $cdesk_dir ) {
	if ( ! is_dir( WP_CONTENT_DIR . '/' . $cdesk_dir ) ) {
		mkdir( WP_CONTENT_DIR . '/' . $cdesk_dir, 0755, true );
	}
}

define( 'DB_NAME', 'communitydesk_tests' );
define( 'DB_USER', $cdesk_env( 'DB_USER', 'root' ) );
define( 'DB_PASSWORD', $cdesk_env( 'DB_PASSWORD', 'root' ) );
define( 'DB_HOST', $cdesk_env( 'DB_HOST', 'localhost:' . getenv( 'HOME' ) . '/Library/Application Support/Local/run/QMMv42inQ/mysql/mysqld.sock' ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
$table_prefix = 'wptests_';

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Site' );
define( 'WP_PHP_BINARY', PHP_BINARY );
define( 'WP_DEBUG', true );
