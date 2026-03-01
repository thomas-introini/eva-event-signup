<?php

$_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $_tests_dir ) {
	$_tests_dir = '/tmp/wordpress-tests-lib';
}

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "Could not find WordPress test library in {$_tests_dir}.\n" );
	fwrite( STDERR, "Install it with tests/install-wp-tests.sh or set WP_TESTS_DIR.\n" );
	exit( 1 );
}

require_once $_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/eva-event-signup/eva-event-signup.php';

		if ( class_exists( 'EVA_Event_Plugin' ) ) {
			EVA_Event_Plugin::activate();
			EVA_Event_Plugin::instance();
		}
	}
);

require $_tests_dir . '/includes/bootstrap.php';
