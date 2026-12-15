<?php declare(strict_types=1);
/**
 * Removal of the random params from the URLs of external resources.
 */
final class Nunil_Clean_Random_ParamsTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\NUNIL\no_unsafe_inline_activate( false );
	}

	public function tear_down(): void {
		\NUNIL\no_unsafe_inline_deactivate( false );
		parent::tear_down();
	}

	/**
	 * @dataProvider urlProvider
	 */
	public function test_random_params_are_removed( string $url, string $expected ): void {
		$capture = new \NUNIL\Nunil_Capture();
		$method  = new ReflectionMethod( $capture, 'clean_random_params' );
		nunil_test_accessible( $method );
		$this->assertSame( $expected, $method->invoke( $capture, $url ) );
	}

	public function urlProvider(): array {
		return array(
			'both params'    => array( 'https://example.org/a.js?rand=1&random=2&ver=3', 'https://example.org/a.js?ver=3' ),
			'rand only'      => array( 'https://example.org/a.js?ver=3&rand=123', 'https://example.org/a.js?ver=3' ),
			'random only'    => array( 'https://example.org/a.js?random=0.42', 'https://example.org/a.js' ),
			'no params'      => array( 'https://example.org/a.js', 'https://example.org/a.js' ),
			'other params'   => array( 'https://example.org/a.js?ver=3&randomize=1', 'https://example.org/a.js?ver=3&randomize=1' ),
		);
	}
}
