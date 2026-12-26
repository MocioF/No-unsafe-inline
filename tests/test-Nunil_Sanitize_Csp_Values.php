<?php declare(strict_types=1);
/**
 * Values of the settings that go as they are in the policy and in the reporting headers:
 * base rules, trusted-types, reporting endpoints and group name.
 */

use NUNIL\Nunil_Lib_Utils as Utils;

final class Nunil_Sanitize_Csp_ValuesTest extends \WP_UnitTestCase {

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
	 * Source lists.
	 *
	 * @return array<string, array{string, string, array<string>}>
	 */
	public function source_lists(): array {
		return array(
			'plain'              => array( "'self' https://cdn.example.com data:", "'self' https://cdn.example.com data:", array() ),
			'spaces'             => array( "  'self'\n\thttps://a.example.com  ", "'self' https://a.example.com", array() ),
			'semicolon'          => array( "'self'; object-src *", 'object-src *', array( "'self';" ) ),
			'comma'              => array( "'self', https://a.example.com", 'https://a.example.com', array( "'self'," ) ),
			'percent-encoded'    => array( 'https://a.example.com/a%20b/', 'https://a.example.com/a%20b/', array() ),
			'tags'               => array( "'self' <b>x</b>", "'self' x", array() ),
			'not ascii'          => array( "'self' https://bücher.example", "'self'", array( 'https://bücher.example' ) ),
			'hash and wildcards' => array( "'sha256-AAA=' *.example.com:* wss:", "'sha256-AAA=' *.example.com:* wss:", array() ),
		);
	}

	/**
	 * Sanitizes a source list.
	 *
	 * @dataProvider source_lists
	 * @param string        $value   The list.
	 * @param string        $kept    The sanitized list.
	 * @param array<string> $dropped The sources dropped.
	 * @return void
	 */
	public function test_source_list( string $value, string $kept, array $dropped ): void {
		$removed = array();
		$this->assertSame( $kept, Utils::sanitize_source_list( $value, $removed ) );
		$this->assertSame( $dropped, $removed );
	}

	public function test_base_rules_keep_only_valid_sources(): void {
		$rules = $this->admin()->sanitize_base_rule(
			array(
				'script-src_base_rule' => "'self'; object-src *",
				'img-src_base_rule'    => "'self' https://a.example.com/a%20b/",
			)
		);
		$this->assertSame( 'object-src *', $rules['script-src_base_rule'], 'No more a directive: object-src is read as a host' );
		$this->assertSame( "'self' https://a.example.com/a%20b/", $rules['img-src_base_rule'] );
		$this->assertSame( "'self'", $rules['default-src_base_rule'], 'The other rules are kept' );
		$this->assertContains( 'nunil-base-rule-sources', self::messages() );
	}

	public function test_base_rules_without_changes_give_no_message(): void {
		$this->admin()->sanitize_base_rule( (array) get_option( 'no-unsafe-inline-base-rule' ) );
		$this->assertSame( array(), self::messages() );
	}

	/**
	 * Sources with no effect in a directive.
	 *
	 * @return array<string, array{string, string, array<string>}>
	 */
	public function ineffective_sources(): array {
		return array(
			'hash in font-src'          => array( 'font-src', "'self' https: data: 'sha256-/c7E8/msDzxqztxYjX8f3SYsZnYbUycQVI+2QY73cDw='", array( "'sha256-/c7E8/msDzxqztxYjX8f3SYsZnYbUycQVI+2QY73cDw='" ) ),
			'inline keywords in img-src' => array( 'img-src', "'self' 'unsafe-inline' 'nonce-abc' 'report-sample' 'UNSAFE-HASHES'", array( "'unsafe-inline'", "'nonce-abc'", "'report-sample'", "'UNSAFE-HASHES'" ) ),
			'eval in style-src'         => array( 'style-src', "'self' 'unsafe-eval' 'strict-dynamic' 'unsafe-inline' 'sha384-x'", array( "'unsafe-eval'", "'strict-dynamic'" ) ),
			'script-src'                => array( 'script-src', "'self' 'unsafe-eval' 'wasm-unsafe-eval' 'strict-dynamic' 'unsafe-hashes' 'sha512-x' 'nonce-y'", array() ),
			'default-src'               => array( 'default-src', "'self' 'unsafe-eval' 'unsafe-inline' 'sha256-x'", array() ),
			'none alone'                => array( 'object-src', "'none'", array() ),
			'none with others'          => array( 'object-src', "'none' blob:", array( "'none'" ) ),
			'frame-ancestors'           => array( 'frame-ancestors', "'self' 'unsafe-inline'", array( "'unsafe-inline'" ) ),
		);
	}

	/**
	 * Finds the sources with no effect.
	 *
	 * @dataProvider ineffective_sources
	 * @param string        $directive The directive.
	 * @param string        $sources   The source list.
	 * @param array<string> $expected  The sources with no effect.
	 * @return void
	 */
	public function test_ineffective_sources( string $directive, string $sources, array $expected ): void {
		$this->assertSame( $expected, Utils::ineffective_sources( $directive, $sources ) );
	}

	public function test_base_rules_warn_about_sources_with_no_effect(): void {
		$rules = $this->admin()->sanitize_base_rule( array( 'font-src_base_rule' => "'self' data: 'sha256-AAA='" ) );
		$this->assertSame( "'self' data: 'sha256-AAA='", $rules['font-src_base_rule'], 'Kept: only a warning' );
		$this->assertContains( 'nunil-base-rule-ineffective', self::messages() );
		$errors = get_settings_errors();
		$this->assertStringContainsString( esc_html( "font-src: 'sha256-AAA='" ), $errors[ array_search( 'nunil-base-rule-ineffective', array_column( $errors, 'code' ), true ) ]['message'] );
	}

	public function test_trusted_types_keeps_only_policy_names_and_keywords(): void {
		$options = $this->sanitize( array( 'trusted-types' => "default dompurify 'allow-duplicates'; script-src * 'NONE' my#policy=1" ) );
		$this->assertSame( "default dompurify script-src * 'NONE' my#policy=1", $options['trusted-types'], 'No more a directive: script-src is read as a policy name' );
		$this->assertContains( 'nunil-trusted-types', self::messages() );
	}

	/**
	 * Names of the Reporting API.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function reporting_names(): array {
		return array(
			'valid'        => array( 'csp-endpoint', 'csp-endpoint' ),
			'upper case'   => array( 'My Group', 'my-group' ),
			'symbols'      => array( 'a@b c!', 'a-b-c-' ),
			'leading'      => array( '1-_group', 'group' ),
			'star'         => array( '*default', '*default' ),
			'dot'          => array( 'csp.v1_a', 'csp.v1_a' ),
			'nothing left' => array( '123', '' ),
		);
	}

	/**
	 * A valid name.
	 *
	 * @dataProvider reporting_names
	 * @param string $name  The name.
	 * @param string $valid The valid name.
	 * @return void
	 */
	public function test_reporting_name( string $name, string $valid ): void {
		$this->assertSame( $valid, Utils::reporting_name( $name ) );
	}

	public function test_the_group_name_is_made_valid(): void {
		$this->assertSame( 'my-group', $this->sanitize( array( 'group_name' => 'My Group' ) )['group_name'] );
		$this->assertContains( 'nunil-group-name', self::messages() );

		$GLOBALS['wp_settings_errors'] = array();
		$this->assertSame( 'csp-endpoint', $this->sanitize( array( 'group_name' => '' ) )['group_name'] );
		$this->assertSame( array(), self::messages(), 'Empty: the default, no message' );
	}

	public function test_endpoints(): void {
		$options = $this->sanitize(
			array(
				'group_name' => 'csp-endpoint',
				'endpoints'  => array(
					array(
						'url'  => 'https://r.example.com/a?t=%3D1',
						'name' => 'Ep One',
					),
					array(
						'url'  => 'https://r.example.com/b;c',
						'name' => 'b',
					),
					array(
						'url'  => 'https://r.example.com/b,c',
						'name' => 'b',
					),
					array(
						'url'  => 'https://r.example.com/x',
						'name' => 'ep-one',
					),
					array(
						'url'  => 'https://r.example.com/y',
						'name' => '',
					),
				),
			)
		);
		$this->assertSame(
			array(
				array(
					'url'  => 'https://r.example.com/a?t=%3D1',
					'name' => 'ep-one',
				),
				array(
					'url'  => 'https://r.example.com/x',
					'name' => 'ep-one-2',
				),
				array(
					'url'  => 'https://r.example.com/y',
					'name' => 'csp-endpoint',
				),
			),
			$options['endpoints']
		);
		$this->assertContains( 'nunil-endpoints-rejected', self::messages() );
		$this->assertContains( 'nunil-endpoints-renamed', self::messages() );
	}
}
