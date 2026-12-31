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
		'https://cdn.example.net:443/d.js',
		'https://cdn.example.net:8443/e.js',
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
	private function host_sources( string $mode, array $urls = self::URLS ): array {
		$options                       = (array) get_option( 'no-unsafe-inline' );
		$options['external_host_mode'] = $mode;
		update_option( 'no-unsafe-inline', $options );

		$rules  = new \NUNIL\Nunil_Base_Src_Rules();
		$parsed = array_map( array( '\League\Uri\UriString', 'parse' ), $urls );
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
				'localhost:8080',
				'example.net',
				'*.example.net',
				'example.net:8443',
				'*.example.net:8443',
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
			array( 'www.example.co.uk', 'cdn.example.co.uk', 'example.org', 'someone.github.io', 'github.io', '192.168.0.1', 'localhost:8080', 'cdn.example.net', 'cdn.example.net:8443' ),
			$this->host_sources( 'host' )
		);
	}

	public function test_scheme_host_mode(): void {
		$this->assertSame(
			array( 'https://www.example.co.uk', 'https://cdn.example.co.uk', 'https://example.org', 'https://someone.github.io', 'https://github.io', 'http://192.168.0.1', 'http://localhost:8080', 'https://cdn.example.net', 'https://cdn.example.net:8443' ),
			$this->host_sources( 'sch-host' )
		);
	}

	public function test_resource_mode_keeps_the_port(): void {
		$this->assertSame(
			array( 'https://cdn.example.net/d.js', 'https://cdn.example.net:8443/e.js' ),
			$this->host_sources( 'resource', array( 'https://cdn.example.net:443/d.js', 'https://cdn.example.net:8443/e.js' ) )
		);
	}

	public function test_a_url_without_scheme_keeps_any_port(): void {
		$this->assertSame(
			array( 'cdn.example.net:8443', 'cdn.example.net:443' ),
			$this->host_sources( 'sch-host', array( '//cdn.example.net:8443/e.js', '//cdn.example.net:443/d.js' ) )
		);
	}

	/**
	 * @dataProvider provide_home_urls
	 */
	public function test_the_resources_of_the_site_are_self( string $home, string $url, string $expected ): void {
		update_option( 'home', $home );
		foreach ( array( 'host', 'sch-host', 'domain', 'resource' ) as $mode ) {
			$this->assertSame( array( $expected ), $this->host_sources( $mode, array( $url ) ), $mode );
		}
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public function provide_home_urls(): array {
		return array(
			'port of the home'          => array( 'http://localhost:8080', 'http://localhost:8080/wp-includes/js/a.js', "'self'" ),
			'home in a subfolder'       => array( 'https://example.com/blog', 'https://example.com/blog/wp-content/b.js', "'self'" ),
			'default port in the url'   => array( 'https://example.com', 'https://example.com:443/c.js', "'self'" ),
			'host in capitals'          => array( 'https://example.com', 'https://EXAMPLE.com/c.js', "'self'" ),
		);
	}

	public function test_another_port_of_the_site_is_not_self(): void {
		update_option( 'home', 'http://localhost:8080' );
		$this->assertSame( array( 'http://localhost:9090' ), $this->host_sources( 'sch-host', array( 'http://localhost:9090/a.js' ) ) );
		$this->assertSame( array( 'http://localhost' ), $this->host_sources( 'sch-host', array( 'http://localhost/a.js' ) ) );
	}

	public function test_scheme_sources(): void {
		$rules  = new \NUNIL\Nunil_Base_Src_Rules();
		$parsed = array_map( array( '\League\Uri\UriString', 'parse' ), self::URLS );
		$this->assertSame( array( 'https:', 'http:' ), $rules->get_scheme_source( $parsed ) );
	}
}
