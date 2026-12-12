<?php declare(strict_types=1);
/**
 * Public Suffix List lookups (NUNIL\Nunil_Public_Suffix).
 *
 * tests/data/test_psl.txt are the official tests of the list
 * (https://github.com/publicsuffix/list/blob/main/tests/test_psl.txt, public domain).
 */
final class Nunil_Public_SuffixTest extends \WP_UnitTestCase {

	public function officialProvider(): array {
		$cases = array();
		$lines = (array) file( __DIR__ . '/data/test_psl.txt' );
		foreach ( $lines as $line ) {
			if ( 1 === preg_match( '/^checkPublicSuffix\((.+?), (.+?)\);/', (string) $line, $m ) && 'null' !== $m[1] ) {
				$cases[ trim( $m[1], "'" ) ] = array( trim( $m[1], "'" ), 'null' === $m[2] ? null : trim( $m[2], "'" ) );
			}
		}
		return $cases;
	}

	/**
	 * @dataProvider officialProvider
	 */
	public function test_official_cases( string $host, ?string $expected ): void {
		if ( null !== $expected ) {
			$expected = \NUNIL\Nunil_Public_Suffix::normalize_host( $expected );
		}
		$this->assertSame( $expected, \NUNIL\Nunil_Public_Suffix::registrable_domain( $host ) );
	}

	public function test_official_cases_are_loaded(): void {
		$this->assertGreaterThan( 70, count( $this->officialProvider() ) );
	}

	/**
	 * @dataProvider hostProvider
	 */
	public function test_registrable_domain( string $host, ?string $expected ): void {
		$this->assertSame( $expected, \NUNIL\Nunil_Public_Suffix::registrable_domain( $host ) );
	}

	public function hostProvider(): array {
		return array(
			'two levels suffix'   => array( 'sub.domain.co.uk', 'domain.co.uk' ),
			'private suffix'      => array( 'someone.github.io', 'someone.github.io' ),
			'private suffix only' => array( 'github.io', null ),
			'final dot'           => array( 'www.example.com.', 'example.com' ),
			'upper case'          => array( 'WWW.Example.COM', 'example.com' ),
			'unknown tld'         => array( 'www.example.invalidtld', 'example.invalidtld' ),
			'one label'           => array( 'localhost', null ),
			'ipv4'                => array( '192.168.0.1', null ),
			'ipv6'                => array( '[2001:db8::1]', null ),
			'empty label'         => array( 'example..com', null ),
			'wildcard rule'       => array( 'a.b.example.ck', 'b.example.ck' ),
			'exception rule'      => array( 'a.www.ck', 'www.ck' ),
		);
	}

	public function test_rules_can_be_added_with_a_filter(): void {
		$this->assertSame( 'example.net', \NUNIL\Nunil_Public_Suffix::registrable_domain( 'shop.example.net' ) );

		$add = function () {
			return array( 'example.net' );
		};
		add_filter( 'no_unsafe_inline_public_suffix_list', $add );
		$this->assertSame( 'shop.example.net', \NUNIL\Nunil_Public_Suffix::registrable_domain( 'shop.example.net' ) );
		$this->assertNull( \NUNIL\Nunil_Public_Suffix::registrable_domain( 'example.net' ) );
		remove_filter( 'no_unsafe_inline_public_suffix_list', $add );
	}
}
