<?php
/**
 * Loads WordPress with only CommunityDesk active.
 */

require dirname( __DIR__ ) . '/vendor/autoload.php';

putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );
$cdesk_wp_tests = getenv( 'WP_PHPUNIT__DIR' );

require_once $cdesk_wp_tests . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	function () {
		require dirname( __DIR__ ) . '/communitydesk/communitydesk.php';
	}
);

require $cdesk_wp_tests . '/includes/bootstrap.php';

CommunityDesk\Installer::activate();

require __DIR__ . '/TestCase.php';
