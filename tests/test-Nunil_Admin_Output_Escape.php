<?php declare(strict_types=1);
/**
 * Data from outside in the admin pages (1.4.0, phase 6).
 *
 * - The public endpoint of the violation reports wrote document-uri, line-number and
 *   column-number of a report in the log as they were, and the logs table printed the
 *   messages without escaping: anyone could store HTML run in the Logs tab.
 * - The report of the clustering, inserted as HTML, contained directive, event attribute and
 *   tag name of the captured rows without escaping.
 */

use NUNIL\Nunil_Lib_Log as Log;

final class Nunil_Admin_Output_EscapeTest extends \WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		require_once __DIR__ . '/benchmark/class-nunil-bench-fixtures.php';
		require_once __DIR__ . '/benchmark/class-nunil-bench-runner.php';
		require_once dirname( __DIR__ ) . '/admin/partials/class-no-unsafe-inline-admin-logs-table.php';
	}

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		add_filter( 'no_unsafe_inline_violation_reports_per_minute', '__return_zero' );
	}

	public function tear_down(): void {
		remove_filter( 'no_unsafe_inline_violation_reports_per_minute', '__return_zero' );
		Log::init( new \NUNIL\log\Nunil_Lib_Log_Db(), Log::ERROR );
		Nunil_Bench_Runner::delete_models();
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * The messages of the logs.
	 *
	 * @return array<int, string>
	 */
	private function log_messages(): array {
		global $wpdb;
		return array_map( 'strval', (array) $wpdb->get_col( "SELECT message FROM {$wpdb->prefix}nunil_logs ORDER BY created_at" ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Sends a report-uri report of a blocked inline script during the capture.
	 *
	 * @param array<string, mixed> $body The csp-report object.
	 * @return void
	 */
	private function send_inline_report( array $body ): void {
		$options                       = (array) get_option( 'no-unsafe-inline' );
		$options['script-src_enabled'] = 1;
		update_option( 'no-unsafe-inline', $options );
		$tools                    = (array) get_option( 'no-unsafe-inline-tools' );
		$tools['capture_enabled'] = 1;
		update_option( 'no-unsafe-inline-tools', $tools );
		Log::init( new \NUNIL\log\Nunil_Lib_Log_Db(), Log::DEBUG );

		$report  = array(
			'csp-report' => array_merge(
				array(
					'document-uri'       => home_url( '/' ),
					'violated-directive' => 'script-src-elem',
					'blocked-uri'        => 'inline',
					'source-file'        => home_url( '/' ),
				),
				$body
			),
		);
		$request = new \WP_REST_Request( 'POST', '/no-unsafe-inline/v1/capture-by-violation' );
		$request->set_header( 'Content-Type', 'application/csp-report' );
		$request->set_body( (string) wp_json_encode( $report ) );
		( new \NUNIL\Nunil_Capture_CSP_Violations() )->capture_violations( $request );
	}

	public function test_report_values_are_escaped_in_the_log(): void {
		$this->send_inline_report(
			array(
				'document-uri'  => home_url( '/<img src=x onerror=alert(1)>' ),
				'line-number'   => '<svg onload=alert(2)>',
				'column-number' => '"><script>alert(3)</script>',
			)
		);
		$messages = $this->log_messages();
		$this->assertCount( 1, $messages );
		$this->assertStringNotContainsString( '<img', $messages[0] );
		$this->assertStringNotContainsString( '<svg', $messages[0] );
		$this->assertStringNotContainsString( '<script', $messages[0] );
		$this->assertStringContainsString( '&lt;img src=x onerror=alert(1)&gt;', $messages[0], 'The page is still recognizable' );
	}

	public function test_numeric_line_and_column_are_kept(): void {
		$this->send_inline_report(
			array(
				'line-number'   => 12,
				'column-number' => '7',
			)
		);
		$messages = $this->log_messages();
		$this->assertCount( 1, $messages );
		$this->assertStringContainsString( 'column-number: 7', $messages[0] );
		$this->assertStringContainsString( 'line-number: 12', $messages[0] );
	}

	/**
	 * Messages as they could be stored, and what the table must print.
	 *
	 * @return array<string, array{string, array<int, string>, array<int, string>}>
	 */
	public function messages(): array {
		return array(
			'event handler'    => array( 'x <img src=x onerror=alert(1)> y', array( 'x ', ' y' ), array( '<img', 'onerror' ) ),
			'script'           => array( '<script>alert(1)</script>', array(), array( '<script' ) ),
			'svg'              => array( '<svg onload=alert(1)>', array(), array( '<svg', 'onload=' ) ),
			'allowed markup'   => array( 'Error:<br />line 1<pre><code>a &lt; b</code></pre>', array( '<br />', '<pre><code>a &lt; b</code></pre>' ), array() ),
			'attributes of pre' => array( '<pre onclick="alert(1)">x</pre>', array( '<pre>x</pre>' ), array( 'onclick' ) ),
		);
	}

	/**
	 * @dataProvider messages
	 * @param string             $message The stored message.
	 * @param array<int, string> $kept    Parts that must be printed.
	 * @param array<int, string> $removed Parts that must not be printed.
	 * @return void
	 */
	public function test_logs_table_prints_only_the_allowed_markup( string $message, array $kept, array $removed ): void {
		$html = \NUNIL\admin\partials\No_Unsafe_Inline_Admin_Logs_Table::message_html( $message );
		foreach ( $kept as $part ) {
			$this->assertStringContainsString( $part, $html );
		}
		foreach ( $removed as $part ) {
			$this->assertStringNotContainsString( $part, $html );
		}
	}

	public function test_long_messages_are_cut_with_balanced_tags(): void {
		$html = \NUNIL\admin\partials\No_Unsafe_Inline_Admin_Logs_Table::message_html( '<pre><code>' . str_repeat( 'a', 2000 ) . '</code></pre>' );
		$this->assertStringEndsWith( '</code></pre>...', $html );
		$this->assertSame( 1, substr_count( $html, '</pre>' ) );
	}

	public function test_clustering_report_escapes_the_values_of_the_rows(): void {
		global $wpdb;
		Nunil_Bench_Fixtures::configure( 'protect-nonce' );
		Nunil_Bench_Fixtures::seed_db( 300 );
		$wpdb->query( "UPDATE {$wpdb->prefix}nunil_inline_scripts SET tagname = 'x<b' WHERE tagname = 'script'" ); // phpcs:ignore WordPress.DB
		$report = \NUNIL\Nunil_Clustering::cluster_by_dbscan()['report'];
		$this->assertStringContainsString( 'x&lt;b', $report );
		$this->assertStringNotContainsString( 'x<b', $report );
	}
}
