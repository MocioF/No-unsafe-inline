<?php
/**
 * PHPUnit bootstrap file
 *
 * @package No_Unsafe_Inline
 */

$_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	echo "Could not find $_tests_dir/includes/functions.php, have you run bin/install-wp-tests.sh ?" . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// https://make.wordpress.org/core/2021/09/27/changes-to-the-wordpress-core-php-test-suite/
require_once dirname( dirname( __FILE__ ) ) . "/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php";

// Give access to tests_add_filter() function.
require_once $_tests_dir . '/includes/functions.php';

if ( ! function_exists( 'nunil_test_accessible' ) ) {
	/**
	 * Makes a private or protected member accessible through reflection.
	 *
	 * Needed only before PHP 8.1: since 8.1 reflection can always access them, and since
	 * 8.5 setAccessible() is deprecated.
	 *
	 * @param \ReflectionMethod|\ReflectionProperty $reflection The member.
	 * @return void
	 */
	function nunil_test_accessible( $reflection ) {
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true );
		}
	}
}

/**
 * Manually load the plugin being tested.
 */
function _manually_load_plugin() {
	require dirname( dirname( __FILE__ ) ) . '/no-unsafe-inline.php';
}
tests_add_filter( 'muplugins_loaded', '_manually_load_plugin' );

// Start up the WP testing environment.
require $_tests_dir . '/includes/bootstrap.php';
