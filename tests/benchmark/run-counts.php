<?php
/**
 * Runs every benchmark scenario once and records the counters (level 1 metrics).
 *
 * Usage:
 *   WP_TESTS_DIR=/path/to/wordpress-tests-lib php tests/benchmark/run-counts.php [--filter=<substring>] [--out=<file>]
 *
 * Counters (SQL queries, option writes, writes of the persistent models) do not depend on the
 * machine: they are compared as they are. The time is measured once and is only indicative:
 * use PHPBench (make bench) to compare times.
 *
 * Results are written to tests/benchmark/results/<commit>-counts.json.
 *
 * @package No_unsafe-inline
 * @subpackage Tests
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions, WordPress.Security.EscapeOutput

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$nunil_args = getopt( '', array( 'filter::', 'out::' ) );

/**
 * Returns the mode Xdebug is running in.
 *
 * @return string 'not loaded', 'off', or the active modes (e.g. 'coverage', 'develop,debug').
 */
function nunil_xdebug_mode() {
	if ( ! extension_loaded( 'xdebug' ) ) {
		return 'not loaded';
	}
	if ( function_exists( 'xdebug_info' ) ) {
		$modes = xdebug_info( 'mode' );
		if ( is_array( $modes ) ) {
			return empty( $modes ) ? 'off' : implode( ',', $modes );
		}
	}
	$mode = getenv( 'XDEBUG_MODE' );
	if ( false === $mode ) {
		$mode = (string) ini_get( 'xdebug.mode' );
	}
	return '' === $mode ? 'unknown' : $mode;
}

$nunil_xdebug = nunil_xdebug_mode();
if ( ! in_array( $nunil_xdebug, array( 'not loaded', 'off' ), true ) ) {
	fwrite( STDERR, "WARNING: Xdebug is active (mode: $nunil_xdebug), times are not reliable. Run with XDEBUG_MODE=off (make bench-counts does it).\n" );
}

require __DIR__ . '/bootstrap.php';

$nunil_plugin_dir = dirname( dirname( __DIR__ ) );
$nunil_commit     = trim( (string) shell_exec( 'git -C ' . escapeshellarg( $nunil_plugin_dir ) . ' rev-parse --short HEAD 2>/dev/null' ) );
$nunil_dirty      = '' !== trim( (string) shell_exec( 'git -C ' . escapeshellarg( $nunil_plugin_dir ) . ' status --porcelain -- src includes public mu-plugin 2>/dev/null' ) );

$nunil_result = array(
	'meta'      => array(
		'commit'      => $nunil_commit . ( $nunil_dirty ? '-dirty' : '' ),
		'date'        => gmdate( 'c' ),
		'php'         => PHP_VERSION,
		'libxml'      => LIBXML_DOTTED_VERSION,
		'dom_method'  => Nunil_Bench_Runner::dom_method(),
		'wp'          => get_bloginfo( 'version' ),
		'xdebug'      => $nunil_xdebug,
		'opcache_cli' => (bool) ini_get( 'opcache.enable_cli' ),
	),
	'scenarios' => array(),
);

$nunil_runner = new Nunil_Bench_Runner();
$nunil_runner->hook( true );

foreach ( Nunil_Bench_Runner::scenarios() as $nunil_key => $nunil_scenario ) {
	if ( ! empty( $nunil_args['filter'] ) && false === strpos( $nunil_key, (string) $nunil_args['filter'] ) ) {
		continue;
	}
	$nunil_run = $nunil_runner->run_scenario( $nunil_scenario );

	$nunil_result['scenarios'][ $nunil_key ] = array(
		'counters'    => $nunil_run['counters'],
		'time_ms'     => round( $nunil_run['time_ms'], 1 ),
		'memory_peak' => $nunil_run['memory_peak'],
		'html_sha256' => hash( 'sha256', $nunil_run['html'] ),
		'csp_sha256'  => hash( 'sha256', $nunil_run['csp'] ),
	);
	fwrite(
		STDERR,
		sprintf(
			"%-40s %8.1f ms  sql(plugin) S=%-4d W=%-4d  update_option()=%-4d models=%-3d\n",
			$nunil_key,
			$nunil_run['time_ms'],
			$nunil_run['counters']['sql_plugin_select'] ?? 0,
			$nunil_run['counters']['sql_plugin_write'] ?? 0,
			$nunil_run['counters']['option_update_calls'] ?? 0,
			$nunil_run['counters']['model_saves'] ?? 0
		)
	);
}

// Leave the site with the tools disabled.
update_option(
	'no-unsafe-inline-tools',
	array(
		'capture_enabled'   => 0,
		'test_policy'       => 0,
		'enable_protection' => 0,
	)
);

$nunil_out = ! empty( $nunil_args['out'] ) ? (string) $nunil_args['out'] : __DIR__ . '/results/' . $nunil_result['meta']['commit'] . '-' . $nunil_result['meta']['dom_method'] . '-counts.json';
if ( ! is_dir( dirname( $nunil_out ) ) ) {
	mkdir( dirname( $nunil_out ), 0777, true );
}
file_put_contents( $nunil_out, wp_json_encode( $nunil_result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );
fwrite( STDERR, 'Results written to ' . $nunil_out . "\n" );
