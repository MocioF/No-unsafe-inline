<?php declare(strict_types=1);
/**
 * Capture of sources from the CSP violation reports sent to the endpoint of the plugin.
 */
final class Nunil_CSP_Violation_CaptureTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		$options = (array) get_option( 'no-unsafe-inline' );
		foreach ( array( 'script-src', 'style-src', 'img-src', 'worker-src', 'font-src', 'media-src', 'object-src', 'base-uri', 'connect-src' ) as $directive ) {
			$options[ $directive . '_enabled' ] = 1;
		}
		update_option( 'no-unsafe-inline', $options );
		add_filter( 'no_unsafe_inline_violation_reports_per_minute', '__return_zero' );
	}

	public function tear_down(): void {
		remove_filter( 'no_unsafe_inline_violation_reports_per_minute', '__return_zero' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Sends a request to the endpoint.
	 *
	 * @param string $body         The body.
	 * @param string $content_type The content type.
	 * @return \WP_REST_Response|null
	 */
	private function request( string $body, string $content_type = 'application/reports+json' ) {
		$request = new \WP_REST_Request( 'POST', '/no-unsafe-inline/v1/capture-by-violation' );
		$request->set_header( 'Content-Type', $content_type );
		$request->set_body( $body );
		return ( new \NUNIL\Nunil_Capture_CSP_Violations() )->capture_violations( $request );
	}

	/**
	 * Sends reports in the format of report-to (Reporting API).
	 *
	 * @param array<int, array<string, mixed>> $bodies The bodies of the reports.
	 * @return void
	 */
	private function send_report_to( array $bodies ): void {
		$reports = array();
		foreach ( $bodies as $body ) {
			$reports[] = array(
				'type' => 'csp-violation',
				'body' => array_merge( array( 'documentURL' => home_url( '/' ) ), $body ),
			);
		}
		$this->request( (string) wp_json_encode( $reports ) );
	}

	/**
	 * Sends a report in the format of report-uri.
	 *
	 * @param array<string, mixed> $body The csp-report object.
	 * @return void
	 */
	private function send_report_uri( array $body ): void {
		$this->request( (string) wp_json_encode( array( 'csp-report' => array_merge( array( 'document-uri' => home_url( '/' ) ), $body ) ) ), 'application/csp-report' );
	}

	/**
	 * The external sources recorded.
	 *
	 * @return array<int, string> "directive tagname src_attrib" for each row.
	 */
	private function external_rows(): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT directive, tagname, src_attrib FROM {$wpdb->prefix}nunil_external_scripts ORDER BY ID", ARRAY_A );
		return array_map(
			function ( $row ) {
				return $row['directive'] . ' ' . $row['tagname'] . ' ' . $row['src_attrib'];
			},
			(array) $rows
		);
	}

	/**
	 * The inline contents recorded.
	 *
	 * @return array<int, string> "directive tagname whitelist script" for each row.
	 */
	private function inline_rows(): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT directive, tagname, whitelist, script FROM {$wpdb->prefix}nunil_inline_scripts ORDER BY ID", ARRAY_A );
		return array_map(
			function ( $row ) {
				return $row['directive'] . ' ' . $row['tagname'] . ' ' . $row['whitelist'] . ' ' . $row['script'];
			},
			(array) $rows
		);
	}

	/**
	 * @dataProvider blocked_values
	 */
	public function test_the_source_of_a_blocked_value( string $blocked, string $expected ): void {
		$this->assertSame( $expected, \NUNIL\Nunil_Capture_CSP_Violations::blocked_source( $blocked ) );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public function blocked_values(): array {
		return array(
			'CSP3 blob'           => array( 'blob', 'blob:' ),
			'CSP3 data'           => array( 'data', 'data:' ),
			'CSP3 upper case'     => array( 'DATA', 'data:' ),
			'filesystem'          => array( 'filesystem', 'filesystem:' ),
			'whole data URL'      => array( 'data:image/png;base64,iVBORw0KGgo=', 'data:' ),
			'whole blob URL'      => array( 'blob:https://example.org/1fc315b3-229b', 'blob:' ),
			'https'               => array( 'https://cdn.example.com/a.js?ver=1', 'https://cdn.example.com/a.js?ver=1' ),
			'wss'                 => array( 'wss://ws.example.com/socket', 'wss://ws.example.com/socket' ),
			'inline'              => array( 'inline', '' ),
			'eval'                => array( 'eval', '' ),
			'wasm-eval'           => array( 'wasm-eval', '' ),
			'trusted types'       => array( 'trusted-types-sink', '' ),
			'empty'               => array( '', '' ),
			'javascript: URL'     => array( 'javascript:alert(1)', '' ),
			'other scheme'        => array( 'chrome-extension://abc/a.js', '' ),
		);
	}

	public function test_scheme_sources_are_recorded_as_schemes(): void {
		$this->send_report_to(
			array(
				array(
					'blockedURL'         => 'blob',
					'effectiveDirective' => 'worker-src',
				),
				array(
					'blockedURL'         => 'data',
					'effectiveDirective' => 'img-src',
				),
			)
		);
		$this->assertSame( array( 'worker-src v-capt blob:', 'img-src v-capt data:' ), $this->external_rows() );
	}

	public function test_the_base_rules_suggest_the_reported_sources(): void {
		$this->send_report_to(
			array(
				array(
					'blockedURL'         => 'blob',
					'effectiveDirective' => 'worker-src',
				),
				array(
					'blockedURL'         => 'https://img.example.com/a.png',
					'effectiveDirective' => 'img-src',
				),
			)
		);
		wp_cache_flush();
		$suggestions = array();
		foreach ( ( new \NUNIL\Nunil_Base_Src_Rules() )->get_db_entries() as $entry ) {
			$suggestions[] = $entry['directive'] . ' ' . $entry['source'];
		}
		$this->assertContains( 'worker-src blob:', $suggestions );
		$this->assertContains( 'img-src https://img.example.com', $suggestions );
		$this->assertNotContains( 'worker-src ' . wp_parse_url( home_url(), PHP_URL_HOST ), $suggestions, 'Not the host of the site' );
	}

	public function test_external_resources_are_recorded(): void {
		$this->send_report_to(
			array(
				array(
					'blockedURL'         => 'https://img.example.com/a.png?x=1',
					'effectiveDirective' => 'img-src',
				),
				array(
					'blockedURL'         => 'https://media.example.com/v.mp4',
					'effectiveDirective' => 'media-src',
				),
				array(
					'blockedURL'         => 'https://other.example.com/',
					'effectiveDirective' => 'base-uri',
				),
			)
		);
		$this->assertSame(
			array(
				'img-src v-capt https://img.example.com/a.png?x=1',
				'media-src v-capt https://media.example.com/v.mp4',
				'base-uri v-capt https://other.example.com/',
			),
			$this->external_rows()
		);
	}

	public function test_scripts_and_styles_added_by_scripts_are_recorded(): void {
		$this->send_report_to(
			array(
				array(
					'blockedURL'         => 'https://cdn.example.com/a.js',
					'effectiveDirective' => 'script-src-elem',
				),
				array(
					'blockedURL'         => 'https://cdn.example.com/a.css',
					'effectiveDirective' => 'style-src-elem',
				),
				array(
					'blockedURL'         => 'blob',
					'effectiveDirective' => 'script-src-elem',
				),
			)
		);
		$this->assertSame(
			array(
				'script-src v-capt https://cdn.example.com/a.js',
				'style-src v-capt https://cdn.example.com/a.css',
				'script-src v-capt blob:',
			),
			$this->external_rows()
		);
	}

	public function test_the_recorded_sources_are_not_whitelisted(): void {
		$this->send_report_to(
			array(
				array(
					'blockedURL'         => 'https://cdn.example.com/a.js',
					'effectiveDirective' => 'script-src-elem',
				),
			)
		);
		global $wpdb;
		$this->assertSame( '0', $wpdb->get_var( "SELECT whitelist FROM {$wpdb->prefix}nunil_external_scripts" ) );
	}

	public function test_the_report_uri_format_with_violated_directive(): void {
		$this->send_report_uri(
			array(
				'violated-directive' => "img-src 'self'",
				'blocked-uri'        => 'https://img.example.com/b.png',
			)
		);
		$this->assertSame( array( 'img-src v-capt https://img.example.com/b.png' ), $this->external_rows() );
	}

	public function test_the_effective_directive_comes_before_the_violated_one(): void {
		$this->send_report_uri(
			array(
				'effective-directive' => 'font-src',
				'violated-directive'  => "default-src 'self'",
				'blocked-uri'         => 'https://fonts.example.com/a.woff2',
			)
		);
		$this->assertSame( array( 'font-src v-capt https://fonts.example.com/a.woff2' ), $this->external_rows() );
	}

	public function test_inline_samples_are_recorded_by_their_base_directive(): void {
		$this->send_report_to(
			array(
				array(
					'blockedURL'         => 'inline',
					'sourceFile'         => home_url( '/' ),
					'effectiveDirective' => 'script-src-elem',
					'sample'             => 'var a = 1;',
					'lineNumber'         => 12,
					'columnNumber'       => 3,
				),
				array(
					'blockedURL'         => 'inline',
					'sourceFile'         => home_url( '/' ),
					'effectiveDirective' => 'style-src-attr',
					'sample'             => 'color:red',
				),
			)
		);
		$this->assertSame( array( 'script-src v-capt 0 var a = 1;', 'style-src v-capt 0 color:red' ), $this->inline_rows() );
		$this->assertSame( array(), $this->external_rows() );
	}

	public function test_incomplete_samples_and_event_handlers_are_not_recorded(): void {
		$this->send_report_to(
			array(
				array(
					'blockedURL'         => 'inline',
					'sourceFile'         => home_url( '/' ),
					'effectiveDirective' => 'script-src-elem',
					'sample'             => str_repeat( 'a', 40 ),
				),
				array(
					'blockedURL'         => 'inline',
					'sourceFile'         => home_url( '/' ),
					'effectiveDirective' => 'script-src-attr',
					'sample'             => 'alert(1)',
				),
				array(
					'blockedURL'         => 'inline',
					'effectiveDirective' => 'script-src-elem',
					'sample'             => 'var b = 2;',
				),
			)
		);
		$this->assertSame( array(), $this->inline_rows(), 'Truncated sample, event handler, no source file' );
	}

	public function test_eval_is_recorded_as_unsafe_eval(): void {
		$this->send_report_to(
			array(
				array(
					'blockedURL'         => 'eval',
					'effectiveDirective' => 'script-src',
				),
			)
		);
		$this->assertSame( array( "script-src v-capt 'unsafe-eval'" ), $this->external_rows() );
	}

	public function test_reports_of_other_sites_are_ignored(): void {
		$this->send_report_to(
			array(
				array(
					'documentURL'        => 'https://attacker.example.net/',
					'blockedURL'         => 'https://img.example.com/c.png',
					'effectiveDirective' => 'img-src',
				),
			)
		);
		$this->assertSame( array(), $this->external_rows() );
	}

	/**
	 * Documents created by scripts as blob: URLs (the canvas and the block previews of the block
	 * editor): Chromium reports "blob", a whole blob: URL is accepted if it has the origin of the site.
	 */
	public function test_reports_of_blob_documents(): void {
		global $wpdb;
		$audio = 'https://upload.wikimedia.org/wikipedia/commons/d/dd/Armstrong_Small_Step.ogg';
		$this->send_report_uri(
			array(
				'document-uri'        => 'blob',
				'blocked-uri'         => $audio,
				'effective-directive' => 'media-src',
			)
		);
		$this->send_report_to(
			array(
				array(
					'documentURL'        => 'blob:' . home_url( '/0191aa26-639c-4344-bae7-c45ed44b233a' ),
					'blockedURL'         => 'https://media.example.com/v.webm',
					'effectiveDirective' => 'media-src',
				),
				array(
					'documentURL'        => 'blob:https://attacker.example.net/0191aa26',
					'blockedURL'         => 'https://img.example.com/e.png',
					'effectiveDirective' => 'img-src',
				),
			)
		);
		$this->assertSame( array( 'media-src v-capt ' . $audio, 'media-src v-capt https://media.example.com/v.webm' ), $this->external_rows() );
		$this->assertNotContains( 'blob:' . home_url( '/0191aa26-639c-4344-bae7-c45ed44b233a' ), $wpdb->get_col( "SELECT pageurl FROM {$wpdb->prefix}nunil_occurences" ), 'A blob: URL is not a page' );
	}

	public function test_nothing_is_recorded_when_no_directive_is_enabled(): void {
		$options = (array) get_option( 'no-unsafe-inline' );
		foreach ( $options as $key => $value ) {
			if ( '_enabled' === substr( (string) $key, -8 ) ) {
				$options[ $key ] = 0;
			}
		}
		update_option( 'no-unsafe-inline', $options );
		$this->send_report_to(
			array(
				array(
					'blockedURL'         => 'https://img.example.com/d.png',
					'effectiveDirective' => 'img-src',
				),
			)
		);
		$this->assertSame( array(), $this->external_rows() );
	}

	public function test_requests_that_are_not_reports(): void {
		$response = $this->request( '{}', 'text/plain' );
		$this->assertInstanceOf( \WP_REST_Response::class, $response );
		$this->assertSame( 415, $response->get_status(), 'Content type' );

		$response = $this->request( str_repeat( ' ', \NUNIL\Nunil_Capture_CSP_Violations::MAX_BODY_SIZE + 1 ) );
		$this->assertInstanceOf( \WP_REST_Response::class, $response );
		$this->assertSame( 413, $response->get_status(), 'Body size' );

		$this->assertNull( $this->request( '{not json' ), 'Invalid JSON' );
		$this->assertNull( $this->request( '' ), 'Empty body' );
		$this->request( (string) wp_json_encode( array( array( 'type' => 'deprecation', 'body' => array( 'id' => 'x' ) ) ) ) );
		$this->assertSame( array(), $this->external_rows(), 'Other report types' );
	}

	public function test_only_the_first_reports_of_a_request_are_processed(): void {
		$bodies = array();
		for ( $i = 0; $i <= \NUNIL\Nunil_Capture_CSP_Violations::MAX_REPORTS_PER_REQUEST; $i++ ) {
			$bodies[] = array(
				'blockedURL'         => 'https://img.example.com/' . $i . '.png',
				'effectiveDirective' => 'img-src',
			);
		}
		$this->send_report_to( $bodies );
		$this->assertCount( \NUNIL\Nunil_Capture_CSP_Violations::MAX_REPORTS_PER_REQUEST, $this->external_rows() );
	}

	/**
	 * A script added by a script: occurrence in the page, no hashes and no request of the URL.
	 *
	 * @return void
	 */
	public function test_a_script_from_the_reports_is_not_fetched(): void {
		global $wpdb;
		$requests = array();
		$answer   = function ( $pre, $args, $url ) use ( &$requests ) {
			unset( $pre, $args );
			$requests[] = $url;
			return new \WP_Error( 'http_request_failed', 'No network in the test' );
		};
		add_filter( 'pre_http_request', $answer, 10, 3 );
		$this->send_report_to(
			array(
				array(
					'blockedURL'         => 'https://cdn.example.com/a.js',
					'effectiveDirective' => 'script-src-elem',
				),
			)
		);
		remove_filter( 'pre_http_request', $answer, 10 );

		$this->assertSame( array(), $requests, 'The endpoint is public during the capture' );
		$row = $wpdb->get_row( "SELECT ID, sha256 FROM {$wpdb->prefix}nunil_external_scripts", ARRAY_A ); // phpcs:ignore WordPress.DB
		$this->assertIsArray( $row );
		$this->assertNull( $row['sha256'] );
		$occurrences = \NUNIL\Nunil_Lib_Db::get_occ_ids_for_page( home_url( '/' ) );
		$this->assertArrayHasKey( 'external_scripts' . "\0" . $row['ID'], $occurrences );
	}
}
