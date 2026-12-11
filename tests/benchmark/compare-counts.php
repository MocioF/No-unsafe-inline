<?php
/**
 * Compares two files written by run-counts.php.
 *
 * Usage: php tests/benchmark/compare-counts.php <old.json> <new.json>
 *
 * For every scenario it prints the counters of both files and the difference.
 * It exits with 1 if the output (HTML or CSP header) of a scenario differs: for a
 * change made only for performance this must never happen.
 *
 * @package No_unsafe-inline
 * @subpackage Tests
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.PHP.YodaConditions

if ( 'cli' !== PHP_SAPI || $argc < 3 ) {
	fwrite( STDERR, "Usage: php tests/benchmark/compare-counts.php <old.json> <new.json>\n" );
	exit( 2 );
}

/**
 * Reads a results file.
 *
 * @param string $file The file.
 * @return array<string, mixed>
 */
function nunil_read_results( $file ) {
	$data = json_decode( (string) file_get_contents( $file ), true );
	if ( ! is_array( $data ) || ! isset( $data['scenarios'] ) ) {
		fwrite( STDERR, "Invalid file: $file\n" );
		exit( 2 );
	}
	return $data;
}

$nunil_old = nunil_read_results( $argv[1] );
$nunil_new = nunil_read_results( $argv[2] );

printf( "old: %s (%s, PHP %s)\nnew: %s (%s, PHP %s)\n\n", $nunil_old['meta']['commit'], $nunil_old['meta']['dom_method'], $nunil_old['meta']['php'], $nunil_new['meta']['commit'], $nunil_new['meta']['dom_method'], $nunil_new['meta']['php'] );
foreach ( array( 'old' => $nunil_old, 'new' => $nunil_new ) as $nunil_label => $nunil_file ) {
	$nunil_xdebug = $nunil_file['meta']['xdebug'] ?? 'not recorded';
	if ( true === $nunil_xdebug ) {
		$nunil_xdebug = 'loaded, mode not recorded';
	}
	if ( false === $nunil_xdebug ) {
		$nunil_xdebug = 'not loaded';
	}
	if ( ! in_array( $nunil_xdebug, array( 'not loaded', 'off' ), true ) ) {
		echo "NOTE: Xdebug in $nunil_label file: $nunil_xdebug; its times are not reliable (counters are).\n";
	}
}
if ( $nunil_old['meta']['dom_method'] !== $nunil_new['meta']['dom_method'] ) {
	echo "WARNING: different HTML parsers, the outputs are not comparable.\n\n";
}

$nunil_counters = array( 'sql_plugin_select', 'sql_plugin_write', 'sql_plugin_meta', 'sql_other_select', 'sql_other_write', 'sql_other_meta', 'option_update_calls', 'option_writes', 'model_saves' );
$nunil_totals   = array();
$nunil_changed  = array();

printf( "%-34s %-20s %10s %10s %9s\n", 'scenario', 'metric', 'old', 'new', 'diff' );
foreach ( $nunil_old['scenarios'] as $nunil_key => $nunil_o ) {
	if ( ! isset( $nunil_new['scenarios'][ $nunil_key ] ) ) {
		printf( "%-34s missing in new file\n", $nunil_key );
		continue;
	}
	$nunil_n = $nunil_new['scenarios'][ $nunil_key ];
	if ( $nunil_o['html_sha256'] !== $nunil_n['html_sha256'] || $nunil_o['csp_sha256'] !== $nunil_n['csp_sha256'] ) {
		$nunil_changed[] = $nunil_key;
	}
	$nunil_metrics = array();
	foreach ( $nunil_counters as $nunil_c ) {
		$nunil_metrics[ $nunil_c ] = array( $nunil_o['counters'][ $nunil_c ] ?? 0, $nunil_n['counters'][ $nunil_c ] ?? 0 );
	}
	$nunil_metrics['time_ms (1 run)'] = array( $nunil_o['time_ms'], $nunil_n['time_ms'] );
	foreach ( $nunil_metrics as $nunil_m => $nunil_v ) {
		if ( ! isset( $nunil_totals[ $nunil_m ] ) ) {
			$nunil_totals[ $nunil_m ] = array( 0, 0 );
		}
		$nunil_totals[ $nunil_m ][0] += $nunil_v[0];
		$nunil_totals[ $nunil_m ][1] += $nunil_v[1];
		if ( 0 == $nunil_v[0] && 0 == $nunil_v[1] ) {
			continue;
		}
		$nunil_diff = 0 == $nunil_v[0] ? 'new' : sprintf( '%+.1f%%', ( $nunil_v[1] - $nunil_v[0] ) / $nunil_v[0] * 100 );
		printf( "%-34s %-20s %10s %10s %9s\n", $nunil_key, $nunil_m, $nunil_v[0], $nunil_v[1], $nunil_diff );
	}
}

echo "\nTotals over all scenarios\n";
foreach ( $nunil_totals as $nunil_m => $nunil_v ) {
	$nunil_diff = 0 == $nunil_v[0] ? '' : sprintf( '%+.1f%%', ( $nunil_v[1] - $nunil_v[0] ) / $nunil_v[0] * 100 );
	printf( "%-55s %10s %10s %9s\n", $nunil_m, round( $nunil_v[0], 1 ), round( $nunil_v[1], 1 ), $nunil_diff );
}

if ( ! empty( $nunil_changed ) ) {
	echo "\nOUTPUT CHANGED in " . count( $nunil_changed ) . " scenarios:\n  " . implode( "\n  ", $nunil_changed ) . "\n";
	exit( 1 );
}
echo "\nOutput (HTML and CSP header) unchanged in every scenario.\n";
exit( 0 );
