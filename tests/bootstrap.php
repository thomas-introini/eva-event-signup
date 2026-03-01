<?php

$_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $_tests_dir ) {
	$vendor_tests_dir = dirname( __DIR__ ) . '/vendor/wp-phpunit/wp-phpunit';
	if ( file_exists( $vendor_tests_dir . '/includes/functions.php' ) ) {
		$_tests_dir = $vendor_tests_dir;
	} else {
		$_tests_dir = '/tmp/wordpress-tests-lib';
	}
}

if ( ! getenv( 'WP_PHPUNIT__TESTS_CONFIG' ) ) {
	$default_config = '/tmp/wordpress-tests-lib/wp-tests-config.php';
	if ( file_exists( $default_config ) ) {
		putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . $default_config );
	}
}

if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	$polyfills_path = dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills';
	if ( is_dir( $polyfills_path ) ) {
		define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $polyfills_path );
	}
}

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "Could not find WordPress test library in {$_tests_dir}.\n" );
	fwrite( STDERR, "Run composer install or set WP_TESTS_DIR to wp-phpunit location.\n" );
	exit( 1 );
}

require_once $_tests_dir . '/includes/functions.php';

if ( ! function_exists( 'tests_add_filter' ) ) {
	fwrite( STDERR, "WordPress test library is invalid: tests_add_filter() not found.\n" );
	fwrite( STDERR, "Re-run ./tests/install-wp-tests.sh (optionally with a specific WP version, e.g. 6.6).\n" );
	exit( 1 );
}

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
