<?php declare(strict_types=1);
/**
 * Sources of the base rules built from the external resources (NUNIL\Nunil_Base_Src_Rules).
 */
final class Nunil_Base_Src_RulesTest extends \WP_UnitTestCase {

	const URLS = array(
		'https://www.example.co.uk/js/a.js',
		'https://cdn.example.co.uk/js/b.js',
		'https://example.org/css/c.css',
		'https://someone.github.io/lib.js',
		'https://github.io/lib.js',
		'http://192.168.0.1/img.png',
		'http://localhost:8080/x.js',
	);

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * Returns the host sources of URLS with a value of external_host_mode.
	 *
	 * @param string $mode The mode.
	 * @return array<string>
	 */
	private function host_sources( string $mode ): array {
		$options                       = (array) get_option( 'no-unsafe-inline' );
		$options['external_host_mode'] = $mode;
		update_option( 'no-unsafe-inline', $options );

		$rules  = new \NUNIL\Nunil_Base_Src_Rules();
		$parsed = array_map( array( '\League\Uri\UriString', 'parse' ), self::URLS );
		$method = new ReflectionMethod( $rules, 'get_host_source' );
		nunil_test_accessible( $method );
		return $method->invoke( $rules, $parsed );
	}

	public function test_domain_mode(): void {
		$this->assertSame(
			array(
				'example.co.uk',
				'*.example.co.uk',
				'example.org',
				'*.example.org',
				'someone.github.io',
				'*.someone.github.io',
				'github.io',
				'192.168.0.1',
				'localhost',
			),
			$this->host_sources( 'domain' )
		);
	}

	public function test_domain_mode_never_uses_a_wildcard_on_a_public_suffix(): void {
		foreach ( $this->host_sources( 'domain' ) as $source ) {
			$this->assertNotContains( $source, array( '*.co.uk', '*.uk', '*.github.io', '*.io', '*.org', '*.0.1' ) );
		}
	}

	public function test_host_mode(): void {
		$this->assertSame(
			array( 'www.example.co.uk', 'cdn.example.co.uk', 'example.org', 'someone.github.io', 'github.io', '192.168.0.1', 'localhost' ),
			$this->host_sources( 'host' )
		);
	}

	public function test_scheme_host_mode(): void {
		$this->assertSame(
			array( 'https://www.example.co.uk', 'https://cdn.example.co.uk', 'https://example.org', 'https://someone.github.io', 'https://github.io', 'http://192.168.0.1', 'http://localhost' ),
			$this->host_sources( 'sch-host' )
		);
	}

	public function test_scheme_sources(): void {
		$rules  = new \NUNIL\Nunil_Base_Src_Rules();
		$parsed = array_map( array( '\League\Uri\UriString', 'parse' ), self::URLS );
		$this->assertSame( array( 'https:', 'http:' ), $rules->get_scheme_source( $parsed ) );
	}
}
