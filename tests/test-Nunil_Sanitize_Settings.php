<?php declare(strict_types=1);
/**
 * Sanitization of the settings: checkboxes, radios, numbers, tools, trustworthy endpoints.
 */
final class Nunil_Sanitize_SettingsTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
		if ( ! function_exists( 'add_settings_error' ) ) {
			require_once ABSPATH . 'wp-admin/includes/template.php';
		}
		$GLOBALS['wp_settings_errors'] = array();
	}

	public function tear_down(): void {
		$GLOBALS['wp_settings_errors'] = array();
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * The admin object.
	 *
	 * @return \NUNIL\admin\No_Unsafe_Inline_Admin
	 */
	private function admin() {
		$plugin = new \NUNIL\includes\No_Unsafe_Inline();
		return new \NUNIL\admin\No_Unsafe_Inline_Admin( $plugin->get_plugin_name(), $plugin->get_version(), $plugin->get_managed_directives() );
	}

	/**
	 * Sanitizes the current options with some changes.
	 *
	 * @param array<string, mixed> $changes Changes to the options.
	 * @return array<mixed>
	 */
	private function sanitize( array $changes ): array {
		return $this->admin()->sanitize_options( array_merge( (array) get_option( 'no-unsafe-inline' ), $changes ) );
	}

	/**
	 * Codes of the settings messages.
	 *
	 * @return array<string>
	 */
	private static function messages(): array {
		return array_column( get_settings_errors(), 'code' );
	}

	/**
	 * Endpoint URLs.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public function endpoint_urls(): array {
		return array(
			'https'           => array( 'https://r.example.com/csp', true ),
			'HTTPS'           => array( 'HTTPS://r.example.com/csp', true ),
			'http'            => array( 'http://r.example.com/csp', false ),
			'localhost'       => array( 'http://localhost:8080/csp', true ),
			'sub.localhost'   => array( 'http://app.localhost/csp', true ),
			'localhost.evil'  => array( 'http://localhost.example.com/csp', false ),
			'127.0.0.1'       => array( 'http://127.0.0.1/csp', true ),
			'127.0.0.2'       => array( 'http://127.0.0.2/csp', true ),
			'128.0.0.1'       => array( 'http://128.0.0.1/csp', false ),
			'127.0.0.256'     => array( 'http://127.0.0.256/csp', false ),
			'[::1]'           => array( 'http://[::1]:8080/csp', true ),
			'ftp on loopback' => array( 'ftp://localhost/csp', false ),
			'no scheme'       => array( '//r.example.com/csp', false ),
			'empty'           => array( '', false ),
		);
	}

	/**
	 * Only potentially trustworthy URLs.
	 *
	 * @dataProvider endpoint_urls
	 * @param string $url     The URL.
	 * @param bool   $trusted True if accepted.
	 * @return void
	 */
	public function test_trustworthy_endpoint( string $url, bool $trusted ): void {
		$options = $this->sanitize(
			array(
				'endpoints' => array(
					array(
						'url'  => $url,
						'name' => 'a',
					),
					array(
						'url'  => 'https://r.example.com/other',
						'name' => 'b',
					),
				),
			)
		);
		$this->assertCount( $trusted ? 2 : 1, $options['endpoints'] );
	}

	public function test_a_single_endpoint_gets_the_group_name(): void {
		$options = $this->sanitize(
			array(
				'group_name' => 'grp',
				'endpoints'  => array(
					array(
						'url'  => 'https://r.example.com/csp',
						'name' => 'a',
					),
				),
			)
		);
		$this->assertSame( 'grp', $options['endpoints'][0]['name'] );
		$this->assertSame( array(), $this->sanitize( array( 'endpoints' => 'x' ) )['endpoints'] );
	}

	public function test_checkboxes(): void {
		$options = $this->sanitize(
			array(
				'sri_sha384'         => 'on',
				'sri_sha512'         => 'yes',
				'use_strict-dynamic' => 1,
				'protect_admin'      => 0,
			)
		);
		$this->assertSame( 1, $options['sri_sha384'] );
		$this->assertSame( 0, $options['sri_sha512'], 'A value not admitted' );
		$this->assertSame( 1, $options['use_strict-dynamic'] );
		$this->assertSame( 0, $options['protect_admin'] );

		$input = (array) get_option( 'no-unsafe-inline' );
		unset( $input['capture_admin'] );
		$this->assertSame( 0, $this->admin()->sanitize_options( $input )['capture_admin'], 'An unchecked checkbox is not sent' );
	}

	public function test_one_algorithm_is_selected_with_sri(): void {
		$options = $this->sanitize(
			array(
				'sri_link'   => 'on',
				'sri_sha256' => 0,
				'sri_sha384' => 0,
				'sri_sha512' => 0,
			)
		);
		$this->assertSame( 1, $options['sri_sha256'] );
	}

	public function test_radios(): void {
		$options = $this->sanitize(
			array(
				'inline_scripts_mode' => 'sha384',
				'external_host_mode'  => 'domain',
				'style-src_mode'      => 'hash',
				'script-src_mode'     => 'other',
			)
		);
		$this->assertSame( 'sha384', $options['inline_scripts_mode'] );
		$this->assertSame( 'domain', $options['external_host_mode'] );
		$this->assertSame( 'nonce', $options['style-src_mode'], 'hash is not admitted for style-src' );
		$this->assertSame( 'nonce', $options['script-src_mode'] );
	}

	public function test_a_partial_input_keeps_the_saved_radios(): void {
		$options                       = (array) get_option( 'no-unsafe-inline' );
		$options['external_host_mode'] = 'domain';
		$options['style-src_mode']     = 'none';
		update_option( 'no-unsafe-inline', $options );

		$sanitized = $this->admin()->sanitize_options( array( 'img-src_enabled' => 1 ) );
		$this->assertSame( 'domain', $sanitized['external_host_mode'] );
		$this->assertSame( 'none', $sanitized['style-src_mode'] );
		$this->assertSame( 1, $sanitized['img-src_enabled'] );
	}

	public function test_numbers_not_valid_keep_the_previous_value_with_a_message(): void {
		$options = $this->sanitize(
			array(
				'max_age'                  => '-1',
				'max_response_header_size' => 'big',
			)
		);
		$this->assertSame( 10886400, $options['max_age'] );
		$this->assertSame( (array) get_option( 'no-unsafe-inline' )['max_response_header_size'], (array) $options['max_response_header_size'] );
		$this->assertContains( 'max_age', self::messages() );
		$this->assertContains( 'max_response_header_size', self::messages() );

		$options = $this->sanitize(
			array(
				'max_age'                  => '600',
				'max_response_header_size' => 16384,
			)
		);
		$this->assertSame( 600, $options['max_age'] );
		$this->assertSame( 16384, $options['max_response_header_size'] );
	}

	public function test_log_options(): void {
		$options = $this->sanitize(
			array(
				'log_driver' => 'errorlog',
				'log_level'  => 'debug',
			)
		);
		$this->assertSame( 'errorlog', $options['log_driver'] );
		$this->assertSame( 'debug', $options['log_level'] );

		$options = $this->sanitize(
			array(
				'log_driver' => 'file',
				'log_level'  => 'trace',
			)
		);
		$saved = (array) get_option( 'no-unsafe-inline' );
		$this->assertSame( $saved['log_driver'], $options['log_driver'], 'Not admitted: the saved value' );
		$this->assertSame( $saved['log_level'], $options['log_level'] );
	}

	public function test_tools(): void {
		$admin = $this->admin();
		$this->assertSame(
			array( 1, 1, 0 ),
			array_values(
				array_intersect_key(
					$admin->sanitize_tools(
						array(
							'capture_enabled'   => 'on',
							'test_policy'       => '1',
							'enable_protection' => 'yes',
							'other'             => 1,
						)
					),
					array_flip( array( 'capture_enabled', 'test_policy', 'enable_protection' ) )
				)
			)
		);
		$tools = $admin->sanitize_tools(
			array(
				'capture_enabled' => 1,
				'other'           => 1,
			)
		);
		$this->assertArrayNotHasKey( 'other', $tools );
		$this->assertSame( 0, $tools['test_policy'], 'Not sent: unchecked' );

		$tools = $admin->sanitize_tools( null );
		$this->assertSame( 0, $tools['capture_enabled'] );
		$this->assertSame( 0, $tools['enable_protection'] );
	}

	/**
	 * Stores the options of the reports: two endpoints, all the options enabled.
	 *
	 * @return array<mixed> The stored options.
	 */
	private static function store_reports(): array {
		$options = array_merge(
			(array) get_option( 'no-unsafe-inline' ),
			array(
				'use_reports'             => 1,
				'use_report-uri'          => 1,
				'use_report-to'           => 1,
				'add_Report-To'           => 1,
				'add_Reporting-Endpoints' => 1,
				'group_name'              => 'csp-endpoint',
				'max_age'                 => 3600,
				'endpoints'               => array(
					array(
						'url'  => 'https://r.example.com/a',
						'name' => 'a',
					),
					array(
						'url'  => 'https://r.example.com/b',
						'name' => 'b',
					),
				),
			)
		);
		update_option( 'no-unsafe-inline', $options );
		return $options;
	}

	public function test_without_use_reports_the_report_options_are_kept(): void {
		$stored = self::store_reports();
		// As sent by the browser: use_reports unchecked, its fields disabled and not sent.
		$input = $stored;
		foreach ( array( 'use_reports', 'use_report-uri', 'use_report-to', 'add_Report-To', 'add_Reporting-Endpoints', 'group_name', 'max_age', 'endpoints' ) as $name ) {
			unset( $input[ $name ] );
		}
		$saved = $this->admin()->sanitize_options( $input );
		$this->assertSame( 0, $saved['use_reports'] );
		foreach ( array( 'use_report-uri', 'use_report-to', 'add_Report-To', 'add_Reporting-Endpoints' ) as $name ) {
			$this->assertSame( 1, $saved[ $name ], $name );
		}
		$this->assertSame( $stored['endpoints'], $saved['endpoints'] );
		$this->assertSame( 'csp-endpoint', $saved['group_name'] );
		$this->assertSame( 3600, $saved['max_age'] );
	}

	public function test_with_use_reports_the_report_options_change(): void {
		$stored = self::store_reports();
		$input  = $stored;
		foreach ( array( 'use_report-to', 'add_Report-To', 'add_Reporting-Endpoints', 'endpoints' ) as $name ) {
			unset( $input[ $name ] );
		}
		$saved = $this->admin()->sanitize_options( $input );
		$this->assertSame( 1, $saved['use_reports'] );
		$this->assertSame( 1, $saved['use_report-uri'] );
		$this->assertSame( 0, $saved['use_report-to'], 'Unchecked' );
		$this->assertSame( 0, $saved['add_Report-To'], 'Unchecked' );
		$this->assertSame( array(), $saved['endpoints'], 'Endpoints removed by the user' );
	}
}
