<?php
/**
 * Bootstrap for the benchmarks (PHPBench and run-counts.php).
 *
 * It loads WordPress through the test library used by PHPUnit (WP_TESTS_DIR),
 * so the benchmarks run on the same database as the tests.
 * Set WP_TESTS_SKIP_INSTALL=1 to skip the installation of WordPress (PHPBench
 * runs every iteration in a new process: install once, then skip).
 *
 * @package No_unsafe-inline
 * @subpackage Tests
 */

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions, WordPress.WP.GlobalVariablesOverride

$nunil_plugin_dir = dirname( dirname( __DIR__ ) );

// The WordPress test library checks the PHPUnit version: PHPUnit classes have to be autoloadable.
require_once $nunil_plugin_dir . '/vendor/autoload.php';

// The test library prints notes on stdout: PHPBench reads the results of its workers from stdout.
ob_start();
require_once $nunil_plugin_dir . '/tests/bootstrap.php';
$nunil_bootstrap_output = (string) ob_get_clean();
if ( '' !== trim( $nunil_bootstrap_output ) && false !== getenv( 'NUNIL_BENCH_VERBOSE' ) ) {
	fwrite( STDERR, $nunil_bootstrap_output );
}

require_once __DIR__ . '/class-nunil-bench-fixtures.php';
require_once __DIR__ . '/class-nunil-bench-runner.php';

global $wpdb;
$nunil_options = get_option( 'no-unsafe-inline' );
if (
	null === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'nunil_inline_scripts' ) ) ||
	! is_array( $nunil_options ) || ! array_key_exists( 'script-src_enabled', $nunil_options )
) {
	delete_option( 'no-unsafe-inline' );
	\NUNIL\no_unsafe_inline_activate( false );
}

// The mu-plugin must not filter the output of the benchmarks.
if ( \NUNIL\Nunil_Manage_Muplugin::is_nunil_muplugin_installed() ) {
	\NUNIL\Nunil_Manage_Muplugin::toggle_nunil_muplugin_installation();
}

/*
 * Leave the test database as it was found.
 *
 * The tests create the plugin tables as temporary tables, but only if real tables with the
 * same names do not exist: real tables left by the benchmarks would be used by the tests.
 */
register_shutdown_function(
	function () {
		global $wpdb;
		foreach ( array( 'inline_scripts', 'external_scripts', 'event_handlers', 'occurences', 'logs' ) as $nunil_table ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . 'nunil_' . $nunil_table ) . '`' ); // phpcs:ignore WordPress.DB
		}
		$wpdb->query( "DELETE FROM `{$wpdb->options}` WHERE `option_name` LIKE 'no-unsafe-inline%'" ); // phpcs:ignore WordPress.DB
		Nunil_Bench_Runner::delete_models();
		if ( \NUNIL\Nunil_Manage_Muplugin::is_nunil_muplugin_installed() ) {
			\NUNIL\Nunil_Manage_Muplugin::toggle_nunil_muplugin_installation();
		}
	}
);
