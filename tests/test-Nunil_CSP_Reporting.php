<?php declare(strict_types=1);
/**
 * The policy sent by output_csp_headers(): reporting directives and headers, other keywords.
 */

use NUNIL\publc\No_Unsafe_Inline_Public as Nunil_Public;

final class Nunil_CSP_ReportingTest extends \WP_UnitTestCase {

	/**
	 * The policy sent by the plugin.
	 *
	 * @var string
	 */
	private $csp = '';

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		remove_all_filters( 'nunil_output_csp_headers_header_csp' );
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Options with two external endpoints.
	 *
	 * @param array<string, mixed> $changes Options to change.
	 * @return array<mixed>
	 */
	private function options_with_endpoints( array $changes = array() ): array {
		return array_merge(
			(array) get_option( 'no-unsafe-inline' ),
			array(
				'use_reports'             => 1,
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
				'group_name'              => 'csp-endpoint',
				'max_age'                 => 10886400,
				'use_report-uri'          => 1,
				'use_report-to'           => 1,
				'add_Report-To'           => 1,
				'add_Reporting-Endpoints' => 1,
			),
			$changes
		);
	}

	/**
	 * Runs the pipeline and returns the policy.
	 *
	 * @param array<string, mixed> $options    Options to change.
	 * @param array<string, mixed> $tools      Tools to change.
	 * @param array<string, mixed> $base_rules Base rules to change.
	 * @return string
	 */
	private function policy( array $options, array $tools, array $base_rules = array() ): string {
		update_option( 'no-unsafe-inline', array_merge( (array) get_option( 'no-unsafe-inline' ), $options ) );
		update_option( 'no-unsafe-inline-tools', array_merge( (array) get_option( 'no-unsafe-inline-tools' ), $tools ) );
		update_option( 'no-unsafe-inline-base-rule', array_merge( (array) get_option( 'no-unsafe-inline-base-rule' ), $base_rules ) );
		$this->csp = '';
		add_filter(
			'nunil_output_csp_headers_header_csp',
			function ( $csp ) {
				$this->csp = $csp;
				return $csp;
			}
		);
		$public = new Nunil_Public( 'no-unsafe-inline', NO_UNSAFE_INLINE_VERSION );
		$html   = '<!DOCTYPE html><html><head><title>T</title><script>var a = 1;</script></head><body></body></html>';
		$public->output_csp_headers( $public->filter_final_output( $html ) );
		return $this->csp;
	}

	public function test_while_capturing_the_reports_go_to_the_internal_endpoint_only(): void {
		$options  = $this->options_with_endpoints();
		$internal = site_url( '/wp-json/no-unsafe-inline/v1/capture-by-violation' );

		$this->assertSame( $internal, Nunil_Public::report_uri_value( $options, true ) );
		// Only report-uri: with report-to the reports of the blob: documents were lost.
		$this->assertSame( '', Nunil_Public::report_to_value( $options, true ) );
		$this->assertSame( '', Nunil_Public::reporting_endpoints_header_value( $options, true ) );
		$this->assertSame( '', Nunil_Public::report_to_header_value( $options, true ) );
	}

	public function test_without_endpoints_in_use_nothing_is_reported(): void {
		$options = $this->options_with_endpoints( array( 'use_reports' => 0 ) );
		$this->assertSame( '', Nunil_Public::report_uri_value( $options, false ) );
		$this->assertSame( '', Nunil_Public::report_to_value( $options, false ) );
		$this->assertSame( '', Nunil_Public::report_to_header_value( $options, false ) );
		$this->assertSame( '', Nunil_Public::reporting_endpoints_header_value( $options, false ) );

		$options = $this->options_with_endpoints( array( 'endpoints' => array() ) );
		$this->assertSame( '', Nunil_Public::report_uri_value( $options, false ) );
		$this->assertSame( '', Nunil_Public::reporting_endpoints_header_value( $options, false ) );
	}

	public function test_report_uri_lists_the_endpoints(): void {
		$this->assertSame( 'https://r.example.com/a https://r.example.com/b', Nunil_Public::report_uri_value( $this->options_with_endpoints(), false ) );
		$this->assertSame( '', Nunil_Public::report_uri_value( $this->options_with_endpoints( array( 'use_report-uri' => 0 ) ), false ) );
	}

	public function test_report_to_names_the_group(): void {
		$this->assertSame( 'csp-endpoint', Nunil_Public::report_to_value( $this->options_with_endpoints(), false ) );
		$this->assertSame( 'csp-endpoint', Nunil_Public::report_to_value( $this->options_with_endpoints( array( 'group_name' => '' ) ), false ), 'Default group' );
		$this->assertSame( '', Nunil_Public::report_to_value( $this->options_with_endpoints( array( 'use_report-to' => 0 ) ), false ) );
	}

	public function test_the_report_to_header_has_the_group_and_all_the_endpoints(): void {
		$this->assertSame(
			array(
				'group'     => 'csp-endpoint',
				'max_age'   => 600,
				'endpoints' => array(
					array( 'url' => 'https://r.example.com/a' ),
					array( 'url' => 'https://r.example.com/b' ),
				),
			),
			json_decode( Nunil_Public::report_to_header_value( $this->options_with_endpoints( array( 'max_age' => 600 ) ), false ), true )
		);
		$header = json_decode( Nunil_Public::report_to_header_value( $this->options_with_endpoints( array( 'max_age' => '' ) ), false ), true );
		$this->assertSame( 10886400, $header['max_age'], 'Default max_age' );
		$this->assertSame( '', Nunil_Public::report_to_header_value( $this->options_with_endpoints( array( 'add_Report-To' => 0 ) ), false ) );
	}

	public function test_reporting_endpoints_names_the_group_for_the_first_endpoint(): void {
		$this->assertSame(
			'csp-endpoint="https://r.example.com/a", a="https://r.example.com/a", b="https://r.example.com/b"',
			Nunil_Public::reporting_endpoints_header_value( $this->options_with_endpoints(), false )
		);
	}

	public function test_reporting_endpoints_without_an_entry_for_a_group_already_named(): void {
		$one = $this->options_with_endpoints(
			array(
				'endpoints' => array(
					array(
						'url'  => 'https://r.example.com/a',
						'name' => 'csp-endpoint',
					),
				),
			)
		);
		$this->assertSame( 'csp-endpoint="https://r.example.com/a"', Nunil_Public::reporting_endpoints_header_value( $one, false ), 'No leading space' );

		$this->assertSame(
			'a="https://r.example.com/a", b="https://r.example.com/b"',
			Nunil_Public::reporting_endpoints_header_value( $this->options_with_endpoints( array( 'group_name' => 'b' ) ), false )
		);
		$this->assertSame(
			'a="https://r.example.com/a", b="https://r.example.com/b"',
			Nunil_Public::reporting_endpoints_header_value( $this->options_with_endpoints( array( 'use_report-to' => 0 ) ), false ),
			'No report-to directive'
		);
		$this->assertSame( '', Nunil_Public::reporting_endpoints_header_value( $this->options_with_endpoints( array( 'add_Reporting-Endpoints' => 0 ) ), false ) );
	}

	public function test_the_reporting_directives_are_in_the_policy(): void {
		$csp = $this->policy( $this->options_with_endpoints(), array( 'enable_protection' => 1, 'test_policy' => 0, 'capture_enabled' => 0 ) );
		$this->assertStringContainsString( ' report-uri https://r.example.com/a https://r.example.com/b;', $csp );
		$this->assertStringEndsWith( ' report-to csp-endpoint;', $csp );
		$this->assertStringContainsString( "'report-sample'", $csp );

		$csp = $this->policy( array( 'use_reports' => 0 ), array( 'capture_enabled' => 0 ) );
		$this->assertStringNotContainsString( 'report-uri', $csp );
		$this->assertStringNotContainsString( 'report-to', $csp );
		$this->assertStringNotContainsString( "'report-sample'", $csp );

		$csp = $this->policy( array(), array( 'test_policy' => 1, 'capture_enabled' => 1 ) );
		$this->assertStringContainsString( ' report-uri ' . site_url( '/wp-json/no-unsafe-inline/v1/capture-by-violation' ) . ';', $csp );
		$this->assertStringNotContainsString( 'report-to', $csp );
		$this->assertStringContainsString( "'report-sample'", $csp );
	}

	public function test_upgrade_insecure_requests_only_in_the_enforced_policy(): void {
		$csp = $this->policy( array( 'no-unsafe-inline_upgrade_insecure' => 1 ), array( 'enable_protection' => 1, 'test_policy' => 0 ) );
		$this->assertStringStartsWith( 'Content-Security-Policy: upgrade-insecure-requests; ', $csp );

		$csp = $this->policy( array(), array( 'test_policy' => 1 ) );
		$this->assertStringStartsWith( 'Content-Security-Policy-Report-Only: ', $csp );
		$this->assertStringNotContainsString( 'upgrade-insecure-requests', $csp );
	}

	public function test_strict_dynamic_only_in_script_src(): void {
		$csp = $this->policy( array( 'use_strict-dynamic' => 1 ), array( 'enable_protection' => 1 ) );
		$this->assertMatchesRegularExpression( "/ default-src 'self';/", $csp );
		$this->assertMatchesRegularExpression( "/ script-src 'self' 'strict-dynamic' 'nonce-[0-9a-f]+';/", $csp );
		$this->assertDoesNotMatchRegularExpression( "/style-src[^;]*'strict-dynamic'/", $csp );
	}

	/**
	 * Without script-src the scripts fall back to default-src, where the plugin puts no nonce or
	 * hash: with 'strict-dynamic' there (as until 1.3.x) every script was blocked.
	 */
	public function test_no_strict_dynamic_in_default_src_without_script_src(): void {
		$csp = $this->policy(
			array(
				'use_strict-dynamic' => 1,
				'script-src_enabled' => 0,
			),
			array( 'enable_protection' => 1 )
		);
		$this->assertStringNotContainsString( 'script-src', $csp );
		$this->assertStringNotContainsString( "'strict-dynamic'", $csp );
		$this->assertMatchesRegularExpression( "/ default-src 'self';/", $csp );
	}

	public function test_nothing_is_added_to_a_base_rule_none(): void {
		$base = array(
			'default-src_base_rule' => "'none'",
			'script-src_base_rule'  => "'none'",
		);
		foreach ( array( 0, 1 ) as $strict_dynamic ) {
			$csp = $this->policy( array( 'use_strict-dynamic' => $strict_dynamic ), array( 'enable_protection' => 1, 'capture_enabled' => 1 ), $base );
			$this->assertStringContainsString( " default-src 'none'; ", $csp, "strict-dynamic: $strict_dynamic" );
			$this->assertStringContainsString( " script-src 'none'; ", $csp, "strict-dynamic: $strict_dynamic" );
		}
		$this->assertMatchesRegularExpression( "/ style-src 'self' 'nonce-[0-9a-f]+' 'sha256-47DEQpj8HBSa\\+\\/TImW\\+5JCeuQeRkm5NMpJWZG3hSuFU=' 'report-sample';/", $csp, 'The other directives are unchanged' );
	}

	public function test_trusted_types(): void {
		$csp = $this->policy(
			array(
				'use_require-trusted-types-for' => 1,
				'use_trusted-types'             => 1,
				'trusted-types'                 => ' default dompurify ',
			),
			array( 'enable_protection' => 1 )
		);
		$this->assertStringContainsString( "; require-trusted-types-for 'script'; trusted-types default dompurify; ", $csp );
	}

	public function test_no_policy_without_protection_or_test_policy(): void {
		$this->assertSame( '', $this->policy( array(), array( 'enable_protection' => 0, 'test_policy' => 0 ) ) );
	}
}
